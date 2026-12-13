#!/usr/bin/env python3
"""PreToolUse guard for shell commands (Claude Code hook; added 2026-12-07).

Reads the hook input (JSON) on stdin and looks only at the TEXT of the command:

- BLOCKS (exit 2, reason on stderr) a command whose text names a real environment file
  (`.env`, `.env.local`, `.env.<anything>.local`, `.env.native-production`, any other `.env…` name)
  or the folder `~/secrets` (also written as `$HOME/secrets` or `/Users/<name>/secrets`).
  Allowed by name: the committed example files `.env.example` and `.env.native-development`.
- ASKS (permissionDecision "ask") for a real push only (narrowed 2026-12-08, Pedram): a simple command,
  or one part of a compound command (`;`, `&&`, `||`, `|`, `&`, a new line, `( )`, `$( )`, backticks), whose
  program is `git` (after any `VAR=value` prefixes) and one of whose arguments is the word `push`
  (`git push`, `git -C <dir> push`, `git -c x=y push`). `git stash push` is not asked (2026-12-13): it stays on
  this machine. A shell started with `-c '<text>'` (sh, bash, zsh) or
  `eval`, and a here-document fed to a shell, are read as commands too. The words `git` and `push` inside other
  text (code, a commit message, a document, a here-document fed to python) are NOT asked. If the command cannot
  be split into words (an unclosed quote), the old rule applies: it asks when the text holds both words.

It does not read any file and never prints the command back. It cannot see what a command will open
at run time: a name built from pieces, a glob, a recursive search of a folder, or a program that
opens the file itself is NOT caught (see `docs/reviews/command-guard.md`).
"""

import json
import os
import re
import sys

ALLOWED_ENV_NAMES = {".env.example", ".env.native-development"}

# `.env` as a file name: at the start, or after a separator a path or an argument can follow.
# This leaves `process.env`, `import.meta.env` and `$env` alone.
ENV_NAME = re.compile(r"(?:^|(?<=[\s/'\"=(:<>|;&`*{,\\]))(\.env[A-Za-z0-9._-]*)")
SECRETS = re.compile(r"(?:~|\$HOME|\$\{HOME\}|/Users/[^/\s'\"]+|/home/[^/\s'\"]+)/secrets(?:$|[/\s'\"*;|&)])")
GIT = re.compile(r"\bgit\b", re.IGNORECASE)
PUSH = re.compile(r"\bpush\b", re.IGNORECASE)

SHELLS = {"sh", "bash", "zsh", "dash", "ksh"}
ASSIGNMENT = re.compile(r"^[A-Za-z_][A-Za-z0-9_]*=")
HEREDOC = re.compile(r"<<-?\s*(['\"]?)([A-Za-z_][A-Za-z0-9_]*)\1")


class Unparsable(Exception):
    """The command text cannot be split into words (an unclosed quote)."""


def split_commands(text: str) -> list[list[str]]:
    """Split shell text into simple commands, each a list of words with quotes removed.

    Separators: `;`, `&`, `|`, a new line, `(`, `)`, `$(`, a backtick. Quotes and backslashes are honoured, so a
    separator inside a quoted string does not split. A here-document body is fed to its command's stdin: when that
    command is a shell, the body is read as commands; otherwise it is skipped (it is data, not a command).
    """
    commands: list[list[str]] = []
    words: list[str] = []
    word: list[str] = []
    in_word = False
    pending_heredocs: list[tuple[str, bool]] = []
    i = 0
    n = len(text)

    def end_word() -> None:
        nonlocal word, in_word
        if in_word:
            words.append("".join(word))
        word = []
        in_word = False

    def end_command() -> None:
        nonlocal words
        end_word()
        if words:
            commands.append(words)
        words = []

    while i < n:
        c = text[i]
        if c == "\\" and i + 1 < n:
            if text[i + 1] != "\n":
                word.append(text[i + 1])
                in_word = True
            i += 2
            continue
        if c == "'":
            j = text.find("'", i + 1)
            if j < 0:
                raise Unparsable
            word.append(text[i + 1 : j])
            in_word = True
            i = j + 1
            continue
        if c == '"':
            j = i + 1
            buf: list[str] = []
            while j < n and text[j] != '"':
                if text[j] == "\\" and j + 1 < n:
                    buf.append(text[j + 1])
                    j += 2
                    continue
                buf.append(text[j])
                j += 1
            if j >= n:
                raise Unparsable
            word.append("".join(buf))
            in_word = True
            i = j + 1
            continue
        if c == "<" and text.startswith("<<", i) and not text.startswith("<<<", i):
            m = HEREDOC.match(text, i)
            if m:
                end_word()
                program = os.path.basename(words[0]) if words else ""
                skip = 0
                while skip < len(words) and ASSIGNMENT.match(words[skip]):
                    skip += 1
                if skip < len(words):
                    program = os.path.basename(words[skip])
                pending_heredocs.append((m.group(2), program in SHELLS))
                i = m.end()
                continue
        if c == "\n":
            end_command()
            i += 1
            for delimiter, is_shell in pending_heredocs:
                body_lines: list[str] = []
                while i < n:
                    j = text.find("\n", i)
                    line = text[i:] if j < 0 else text[i:j]
                    i = n if j < 0 else j + 1
                    if line.strip() == delimiter:
                        break
                    body_lines.append(line)
                if is_shell:
                    commands.extend(split_commands("\n".join(body_lines)))
            pending_heredocs = []
            continue
        if c in ";&|()`":
            end_command()
            i += 1
            continue
        if c == "$" and i + 1 < n and text[i + 1] == "(":
            end_command()
            i += 2
            continue
        if c in " \t\r":
            end_word()
            i += 1
            continue
        if c == "#" and not in_word:
            j = text.find("\n", i)
            i = n if j < 0 else j
            continue
        word.append(c)
        in_word = True
        i += 1
    end_command()
    return commands


def git_subcommand(args: list[str]) -> str:
    """The git subcommand: the first argument after git's global options. Empty when there is none, or when an option
    is not one of the few known here (the caller then keeps asking)."""
    k = 0
    while k < len(args):
        a = args[k]
        if a in {"-C", "-c"}:
            k += 2
        elif a in {"--no-pager", "-P", "--no-optional-locks"}:
            k += 1
        elif a.startswith("-"):
            return ""
        else:
            return a
    return ""


def is_push(words: list[str]) -> bool:
    """True when this simple command runs git with the word `push` as one of its arguments, or runs a shell or `eval`
    on text that does."""
    k = 0
    while k < len(words) and ASSIGNMENT.match(words[k]):
        k += 1
    if k >= len(words):
        return False
    program = os.path.basename(words[k])
    args = words[k + 1 :]
    if program == "git":
        return git_subcommand(args) != "stash" and any(a.lower() == "push" for a in args)
    if program in SHELLS:
        for idx, a in enumerate(args):
            if a.startswith("-") and "c" in a[1:] and idx + 1 < len(args):
                return any(is_push(cmd) for cmd in split_commands(args[idx + 1]))
        return False
    if program in {"eval", "exec", "command", "env", "sudo", "nohup", "time", "xargs"}:
        rest = args
        if program == "eval":
            return any(is_push(cmd) for cmd in split_commands(" ".join(rest)))
        while rest and (rest[0].startswith("-") or ASSIGNMENT.match(rest[0])):
            rest = rest[1:]
        return is_push(rest)
    return False


def asks_for_push(command: str) -> bool:
    try:
        return any(is_push(words) for words in split_commands(command))
    except Unparsable:
        return bool(GIT.search(command) and PUSH.search(command))


def main() -> int:
    try:
        payload = json.load(sys.stdin)
    except (ValueError, OSError):
        print("command-guard: could not read the hook input; blocked to be safe.", file=sys.stderr)
        return 2

    tool_input = payload.get("tool_input") or {}
    command = tool_input.get("command") if isinstance(tool_input, dict) else None
    if not isinstance(command, str):
        return 0

    for match in ENV_NAME.finditer(command):
        name = match.group(1).rstrip(".")
        if name not in ALLOWED_ENV_NAMES:
            print(
                f"Blocked by the command guard: the command names a real environment file ({name}). "
                "Only .env.example and .env.native-development may be read (CLAUDE.md, Secrets).",
                file=sys.stderr,
            )
            return 2

    if SECRETS.search(command):
        print("Blocked by the command guard: the command names ~/secrets (CLAUDE.md, Secrets).", file=sys.stderr)
        return 2

    if asks_for_push(command):
        print(
            json.dumps(
                {
                    "hookSpecificOutput": {
                        "hookEventName": "PreToolUse",
                        "permissionDecision": "ask",
                        "permissionDecisionReason": "This command runs git with push: a push needs Pedram's word.",
                    }
                }
            )
        )
        return 0

    return 0


if __name__ == "__main__":
    sys.exit(main())
