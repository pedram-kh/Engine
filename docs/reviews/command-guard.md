# The command guard (Claude Code hook), 2026-12-07

**PROD-DATA RISK: NONE** (tooling for the implementing agent; no application code, no migration).

## What it is

A `PreToolUse` hook on the shell tool (`Bash`), registered in `.claude/settings.json`, script `.claude/hooks/command-guard.py`. It
reads the hook input on stdin and looks only at the **text of the command** (`tool_input.command`). The existing `deny` and `ask`
permission rules stay as they were.

- **Blocks** (exit code 2, the reason goes back to the agent) any command whose text names a real environment file: `.env`, `.env.local`,
  `.env.<anything>.local` (so `apps/main/.env.native-staging.local` too), `apps/main/.env.native-production`, and any other name that
  starts with `.env`; and any command that names `~/secrets` (also `$HOME/secrets`, `/Users/<name>/secrets`).
- **Allows by name** the committed example files: `.env.example` (all four in the repository) and `apps/main/.env.native-development`.
  It leaves `process.env`, `import.meta.env` and similar code words alone (the `.env` must stand where a file name stands).
- **Asks** (permission decision `ask`: the person must confirm) for any command that contains the words `git` and `push` in any form:
  `git push`, `git -C <path> push`, extra spaces, inside `sh -c`, in a chain.
- If the hook input cannot be read, it blocks.

Source: https://code.claude.com/docs/en/hooks ("Exit with code 2 to block the action"; the stderr is the message; JSON
`hookSpecificOutput.permissionDecision` with exit 0 for `ask`; the command is at `tool_input.command`; hooks from settings files also run
inside subagents). The JSON field names for `ask` were read from a summary of the page, not from its verbatim text; the live test of the
push (below) is what proves it.

## Tests

1. **Dry cases**, `.claude/hooks/tests/command-guard-cases.json`, run with
   `python3 -I .claude/hooks/tests/run-command-guard-cases.py .claude/hooks/command-guard.py .claude/hooks/tests/command-guard-cases.json`:
   24 of 24 as expected (12 block, 7 allow, 5 ask). Break-reverts on a copy outside the repository: adding `.env.local` to the allowed
   names turned case 6 red (23 of 24); making every block return 0 turned all 12 block cases red (12 of 24). Copies removed.
2. **Live, through Claude Code itself**, with a throwaway folder outside the repository holding a dummy file named `.env` with the word
   "dummy" (the folder was removed afterwards):
   - `cat <folder>/.env`: **blocked** by the hook.
   - `grep -r dummy <folder>/.env`: **blocked**.
   - `python3 -c "print(open('<folder>/.env').read())"`: **blocked**.
   - `head -3 .env.example` in the repository: **allowed**, printed the example's first lines.
   - The push of this commit is the live test of `ask`: it must show a confirmation (see the report of 2026-12-07).

## What it does NOT stop

The hook reads the command's words, not what the command will open when it runs. Shown on the dummy file:

- `grep -r dummy <folder>/` (the folder, not the file) **read the dummy `.env`**: a recursive search, a glob (`cat .e*`), `find … -exec`,
  or `ls -a` of a folder never names the file.
- A one-line script that **builds the name** (`os.listdir` of the folder, or `'.e' + 'nv'`) **read it**.
- A program or test that opens `.env` by itself (Laravel's `artisan`, `php`, `pnpm` scripts, Docker Compose) reads it without the word in
  the command. That is how the application normally works and is not stopped.
- Other tools than the shell (the `Read` tool is covered by the existing `deny` rules; other tools are not covered by this hook).
- A `push` through something that does not say `git` and `push` in the command text (a script file that pushes, a Git alias).

## The sandbox (not switched on; for the reviewer to rule)

- It would add an operating-system wall: reads and writes outside allowed folders and network calls outside allowed hosts are refused
  whatever the command's text, so `.env` and `~/secrets` could be made unreadable by path, not by word.
- It might break the local test databases: the throwaway PostgreSQL containers (the Docker socket, `localhost` ports such as 5443), MinIO,
  `pnpm`/`composer` downloads, Playwright's browsers and caches outside the repository each need an allowance.
- And `artisan` itself must still read `apps/api/.env` to run tests, so `.env` cannot simply be made unreadable for every process.

## Addendum 2026-12-08: the push rule narrowed (Pedram)

Why: the old rule asked whenever the command's text held the words `git` and `push` anywhere, so a python here-document with
`router.push` and `digit`, or a commit message mentioning a push, stopped for Pedram's confirmation.

What changed (`.claude/hooks/command-guard.py`, the push part only; **the environment-file and `~/secrets` blocks are unchanged**):

- The command is split into simple commands at `;`, `&&`, `||`, `|`, `&`, a new line, `( )`, `$( )` and backticks, honouring quotes and
  backslashes (a separator inside quotes does not split). A `#` comment is ignored.
- It **asks** when one simple command's program is `git` (after any `VAR=value` prefixes; `/usr/bin/git` too) and one of its
  arguments is exactly the word `push`: `git push`, `git -C <dir> push`, `git -c x=y push`, `cd x && git push`.
- It reads inside `sh|bash|zsh -c '<text>'`, `eval`, `env`/`sudo`/`command`/`exec`/`nohup`/`time`/`xargs` prefixes, and a
  here-document fed to a shell (`bash <<EOF … EOF`). A here-document fed to anything else (python, cat) is data and is skipped.
- If the text cannot be split into words (an unclosed quote), the old rule applies (both words anywhere: ask). It fails towards asking.
- The `ask` rules in `.claude/settings.json` (`Bash(git push)`, `Bash(git push *)`) are unchanged.

Tests: 13 dry cases added to `.claude/hooks/tests/command-guard-cases.json`; **37 of 37 as expected** (the 24 earlier cases unchanged).
New ask cases: `git -C . push`, `cd x && git push`, `git -c … push`, `/usr/bin/git push`, a chain, `bash` with a here-document, an
unclosed quote. New allow cases: the python here-document with `router.push` and `digit`, `git commit -m 'before the push'`, a commit
message "git push docs" in a chain, `grep -n "router.push"`, a `# … push` comment, `echo git push`. **Break-revert** on a copy outside
the repository: the git rule changed to never match → 11 ask cases red (26 of 37; the unclosed-quote case stays ask through the
fallback, as designed); copy removed, the original 37 of 37 again.

Still not caught (as before): a push from a script file or a Git alias whose text does not run `git … push` in the command itself, and a
push built from pieces (`git $X`). The live `ask` is proven again by the next real push.

## Addendum 2026-12-13: `git stash push` (PREPARED, NOT APPLIED)

Pedram asked that the guard stop asking for `git stash push`, which stays on this machine. The change is ready in
`command-guard-stash.patch`. **The agent did not apply it:** the guard is the agent's own safety check, and the agent may not
loosen it, also not when asked. Pedram applies it, from the repository root: `git apply docs/reviews/command-guard-stash.patch`.

What it changes: when the Git subcommand is exactly `stash`, the word `push` after it no longer asks. Everything else asks as before;
a Git option the guard does not know makes it ask. The environment-file and `~/secrets` blocks are unchanged.

Tested on a copy outside the repository: 9 new cases (allowed: `git stash push`, the same with a message and a path, `git -C . stash push`;
asks: `git push`, `git stash push && git push origin pl`, `git -C stash push`, `git -c x=stash push origin pl`, `git push origin stash`,
`git --git-dir stash push`). **46 of 46 as expected**; the 37 earlier cases unchanged. The old guard on the new cases: red on exactly the three
`git stash push` cases. Not run: the guard in this repository with the change, because it is not applied here.

## When `.claude/settings.json` is read

Not only at session start. https://code.claude.com/docs/en/settings, "When edits take effect": Claude Code "watches your settings
files and reloads them when they change", including "edits to permissions, hooks"; only some keys (model, effort level, model settings)
are read once at session start. This was confirmed in this session: the hook blocked commands right after the settings file was saved,
without a restart.
