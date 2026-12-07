#!/usr/bin/env python3
"""PreToolUse guard for shell commands (Claude Code hook; added 2026-12-07).

Reads the hook input (JSON) on stdin and looks only at the TEXT of the command:

- BLOCKS (exit 2, reason on stderr) a command whose text names a real environment file
  (`.env`, `.env.local`, `.env.<anything>.local`, `.env.native-production`, any other `.env…` name)
  or the folder `~/secrets` (also written as `$HOME/secrets` or `/Users/<name>/secrets`).
  Allowed by name: the committed example files `.env.example` and `.env.native-development`.
- ASKS (permissionDecision "ask") for any command that contains the words `git` and `push`,
  in any form (`git push`, `git -C … push`, `git  push`, inside a script or a chain).

It does not read any file and never prints the command back. It cannot see what a command will open
at run time: a name built from pieces, a glob, a recursive search of a folder, or a program that
opens the file itself is NOT caught (see `docs/reviews/command-guard.md`).
"""

import json
import re
import sys

ALLOWED_ENV_NAMES = {".env.example", ".env.native-development"}

# `.env` as a file name: at the start, or after a separator a path or an argument can follow.
# This leaves `process.env`, `import.meta.env` and `$env` alone.
ENV_NAME = re.compile(r"(?:^|(?<=[\s/'\"=(:<>|;&`*{,\\]))(\.env[A-Za-z0-9._-]*)")
SECRETS = re.compile(r"(?:~|\$HOME|\$\{HOME\}|/Users/[^/\s'\"]+|/home/[^/\s'\"]+)/secrets(?:$|[/\s'\"*;|&)])")
GIT = re.compile(r"\bgit\b", re.IGNORECASE)
PUSH = re.compile(r"\bpush\b", re.IGNORECASE)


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

    if GIT.search(command) and PUSH.search(command):
        print(
            json.dumps(
                {
                    "hookSpecificOutput": {
                        "hookEventName": "PreToolUse",
                        "permissionDecision": "ask",
                        "permissionDecisionReason": "This command contains git and push: a push needs Pedram's word.",
                    }
                }
            )
        )
        return 0

    return 0


if __name__ == "__main__":
    sys.exit(main())
