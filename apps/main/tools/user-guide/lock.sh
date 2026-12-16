#!/bin/zsh
# A helper's test run under the guide's lock (lock.zsh): one run at a time, a second one waits.
#   lock.sh <command...>   waits for the lock, runs the command in the foreground, gives the lock back (also when it fails or is
#                          stopped); the command's own exit code is returned. Name the run with UG_WHAT="..." (no secrets in it).
#   lock.sh --busy         says who holds the lock and returns at once: 0 = free, 1 = busy (a helper goes on reading meanwhile)
set -u
source ${0:A:h}/lock.zsh
if [[ ${1:-} == --busy ]]; then
  if [[ -d $UG_LOCK ]] && ug_alive; then print -r -- "BUSY  $(ug_holder)"; exit 1; fi
  print 'FREE'; exit 0
fi
(( $# > 0 )) || { print 'usage: lock.sh <command...> | lock.sh --busy'; exit 2 }
trap ug_release EXIT
trap 'exit 130' INT TERM
ug_acquire "${UG_WHAT:-a test run}"
print -r -- "Memory pressure: $(ug_pressure)"
"$@"
