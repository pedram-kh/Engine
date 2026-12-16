# One guide run at a time (Pedram's ruling of 2026-12-16): up to three stage helpers may work at once, but only one run is alive. The
# guide's run (make.sh) and every test run of a helper (through lock.sh) take this lock; a second one WAITS for the first to finish:
# it does not start beside it and does not fail. Sourced by make.sh and lock.sh.
#   The lock is a folder (made in one step, so two cannot both take it); its file `owner` says who holds it: pid, what, since when.
#   A lock whose holder is gone (stopped hard) is taken over.
UG_LOCK=${UG_LOCK:-/tmp/user-guide.lock}
ug_holder() { [[ -r $UG_LOCK/owner ]] && cat $UG_LOCK/owner || print 'starting' }
ug_alive() { local pid; read -r pid _ < $UG_LOCK/owner 2>/dev/null || return 1; kill -0 "$pid" 2>/dev/null }
ug_acquire() {   # ug_acquire WHAT: waits for the lock, then holds it
  local said=0
  while ! mkdir $UG_LOCK 2>/dev/null; do
    if ! ug_alive; then
      sleep 2   # the owner file of a lock just taken is written at once: still none, the holder is gone
      ug_alive || { rm -rf $UG_LOCK; continue }
    fi
    (( said )) || { print -r -- "WAIT  another run holds the guide's lock ($(ug_holder)); this one starts when it ends."; said=1 }
    sleep 5
  done
  print -r -- "$$ $1 since $(date '+%H:%M:%S')" > $UG_LOCK/owner
  (( said )) && print -r -- "GO    the lock is free; starting."
  return 0
}
ug_release() {   # gives the lock back, only if this process holds it
  local pid
  read -r pid _ < $UG_LOCK/owner 2>/dev/null && [[ $pid == $$ ]] && rm -rf $UG_LOCK
  return 0
}
ug_pressure() {   # the Mac's memory pressure, as Activity Monitor colours it (ruling 5 of 2026-12-16)
  case $(sysctl -n kern.memorystatus_vm_pressure_level 2>/dev/null) in
    1) print 'normal (green)' ;;
    2) print 'WARNING (yellow)' ;;
    4) print 'CRITICAL (red)' ;;
    *) print 'unknown' ;;
  esac
}
