#!/usr/bin/env zsh
# The finished guides (the reviewer's prompt of 2026-12-16, part 4): four guides (the agency, the creator, the editor, the client),
# each one web page and one PDF, made from the folders of docs/user-guide. Nothing it builds is committed.
#
#   apps/main/tools/user-guide/build.sh            the four PDFs, and the site when GUIDE_PASSWORD is set
#   apps/main/tools/user-guide/build.sh --draft    the same, but a screen with no picture yet is listed instead of red
#
# Where: ~/Desktop/catalyst-user-guide/pdf/<reader>.pdf (no lock) and ~/Desktop/catalyst-user-guide/site/ (index.html, one folder
# per reader, robots.txt; every page locked with the password). GUIDE_OUT names another folder (used to test the lock).
#
# The password comes from the environment variable GUIDE_PASSWORD and from nowhere else. This script never prints it, never writes
# it to a file and never asks for it. Without it the PDFs are built and the site is not (exit 3). To build the site, in Terminal,
# from the repository folder (the password is typed at the prompt, so it is not kept in the shell's history):
#
#   read -rs "GUIDE_PASSWORD?Password for the guide: " && echo && GUIDE_PASSWORD="$GUIDE_PASSWORD" apps/main/tools/user-guide/build.sh; unset GUIDE_PASSWORD
#
# Exit: 0 built and checked; 1 a check is red (each red line says which); 3 the PDFs are built, the site is not (no password).
set -euo pipefail
setopt no_xtrace

HERE=${0:A:h}
REPO=${HERE:h:h:h:h}
OUT=${GUIDE_OUT:-$HOME/Desktop/catalyst-user-guide}
OUT=${OUT:A}
case ${OUT:t} in
  *guide*) ;;
  *) print -u2 "build.sh: the folder ${OUT} does not have \"guide\" in its name; refusing to write there."; exit 1 ;;
esac

if [[ -n "$(git -C "$REPO" status --porcelain -- docs/user-guide)" ]]; then
  print "Note: docs/user-guide has changes that are not committed; the guides show the folders as they are now."
fi

mkdir -p "$OUT"
cd "$REPO/apps/main"
set +e
node "$HERE/build.mjs" "$OUT" "$@"
code=$?
set -e
case $code in
  0) print "The guides are in ${OUT}: pdf/ (four PDFs) and site/ (open site/index.html, or drop the site folder on a host)." ;;
  3) print "The PDFs are in ${OUT}/pdf. The site was not built: GUIDE_PASSWORD is not set (see the top of build.sh)." ;;
  *) print "The build is red: see the lines above." ;;
esac
exit $code
