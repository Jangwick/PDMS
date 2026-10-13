#!/usr/bin/env bash
# roadmap.sh — phase driver for the PDMS panel revisions.
# Spec: docs/prompts/panel-revisions-devin.md  Plan: ~/.devin/plans/plan-72eccf637388ad58.md
#
#   ./roadmap.sh status                 phase table
#   ./roadmap.sh next                   first phase not yet done
#   ./roadmap.sh verify                 php artisan test + npm lint + npm build (the green gate)
#   ./roadmap.sh commit <phase> "msg"   verify, then atomic commit (<=50 chars)
#   ./roadmap.sh ship <phase> "msg"     verify -> commit -> push main (Vercel auto-deploys)
#   ./roadmap.sh postdeploy <phase>     print Supabase migrate/seed steps for the phase (--run to execute)
#   ./roadmap.sh set <phase> <state>    todo|wip|verified|shipped|done
#
# States live in .roadmap.state (committed, so progress travels with the repo).
# Overrides: PHP_CMD, NPM_CMD (e.g. PHP_CMD="C:/xampp/php/php.exe")

set -euo pipefail
cd "$(dirname "$0")"

PHP_CMD="${PHP_CMD:-php}"
NPM_CMD="${NPM_CMD:-npm}"
GIT_NAME="Johnrick T. Nuñeza"
GIT_EMAIL="Johnrick5609@gmail.com"
STATE_FILE=".roadmap.state"

git_commit() { git -c user.name="$GIT_NAME" -c user.email="$GIT_EMAIL" commit "$@"; }

PHASES=(1-archive 2-security 3-competency 4-trainer-exams 5-vacancy-hr2 6-ml 7-docs)
STATES=(todo wip verified shipped done)

die() { echo "error: $*" >&2; exit 1; }

phase_ok() { local p="$1"; for x in "${PHASES[@]}"; do [[ "$x" == "$p" ]] && return 0; done; die "unknown phase '$p' (one of: ${PHASES[*]})"; }
state_ok() { local s="$1"; for x in "${STATES[@]}"; do [[ "$x" == "$s" ]] && return 0; done; die "unknown state '$s'"; }

get_state() {
  local p="$1"
  [[ -f "$STATE_FILE" ]] || { echo todo; return; }
  grep -E "^${p}:" "$STATE_FILE" | tail -n1 | cut -d: -f2- || true
}

set_state() {
  local p="$1" s="$2"
  phase_ok "$p"; state_ok "$s"
  touch "$STATE_FILE"
  grep -vE "^${p}:" "$STATE_FILE" > "$STATE_FILE.tmp" || true
  echo "${p}:${s}" >> "$STATE_FILE.tmp"
  mv "$STATE_FILE.tmp" "$STATE_FILE"
}

cmd_status() {
  printf '%-18s %s\n' PHASE STATE
  for p in "${PHASES[@]}"; do printf '%-18s %s\n' "$p" "$(get_state "$p")"; done
}

cmd_next() {
  for p in "${PHASES[@]}"; do
    [[ "$(get_state "$p")" != "done" ]] && { echo "$p"; return; }
  done
  echo "all phases done"
}

cmd_verify() {
  echo "== backend: php artisan test =="
  (cd backend && "$PHP_CMD" artisan test)
  echo "== frontend: lint =="
  (cd frontend && "$NPM_CMD" run lint)
  echo "== frontend: build =="
  (cd frontend && "$NPM_CMD" run build)
  echo "GREEN: backend tests + frontend lint + build all passed."
}

do_commit() {
  local msg="$1"
  ((${#msg} <= 50)) || die "commit message is ${#msg} chars (max 50)"
  git add -A
  git_commit -m "$msg"
}

cmd_commit() {
  local p="$1" msg="${2:-}"
  phase_ok "$p"; [[ -n "$msg" ]] || die "commit message required"
  cmd_verify
  set_state "$p" verified
  do_commit "$msg"
  echo "committed. phase $p -> verified"
}

cmd_ship() {
  local p="$1" msg="${2:-}"
  phase_ok "$p"; [[ -n "$msg" ]] || die "commit message required"
  cmd_verify
  set_state "$p" shipped
  do_commit "$msg"
  git push origin main
  echo "shipped to main -> Vercel deploys automatically."
  cmd_postdeploy "$p"
}

cmd_postdeploy() {
  local p="$1" run="${2:-}"
  phase_ok "$p"
  echo "post-deploy for $p (runs against the Supabase .env connection):"
  echo "  cd backend && $PHP_CMD artisan migrate:status"
  echo "  cd backend && $PHP_CMD artisan migrate --pretend   # review the SQL first"
  echo "  cd backend && $PHP_CMD artisan migrate             # never migrate:fresh"
  case "$p" in
    3-competency)  echo "  cd backend && $PHP_CMD artisan db:seed --class=WorkEthicsSeeder" ;;
    5-vacancy-hr2) echo "  cd backend && $PHP_CMD artisan db:seed --class=WorkforceDemoSeeder" ;;
  esac
  if [[ "$run" == "--run" ]]; then
    (cd backend && "$PHP_CMD" artisan migrate)
    echo "migrations run. Run any seeders printed above manually."
  fi
  echo "then: ./roadmap.sh set $p done"
}

case "${1:-status}" in
  status|list)   cmd_status ;;
  next)          cmd_next ;;
  verify|test)   cmd_verify ;;
  commit)        cmd_commit "${2:-}" "${3:-}" ;;
  ship)          cmd_ship "${2:-}" "${3:-}" ;;
  postdeploy)    cmd_postdeploy "${2:-}" "${3:-}" ;;
  set)           set_state "${2:-}" "${3:-}"; cmd_status ;;
  *)             sed -n '2,12p' "$0"; exit 1 ;;
esac
