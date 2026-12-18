#!/usr/bin/env bash
# The nightly mirror of the documentation kept in the team's repositories (cron as root, /etc/cron.d/mizarel).
#
# Light on purpose: the server may be shared. Each repository is a *partial* clone (--filter=blob:none): only the
# commits and the folder trees come down, never the content of the
# code. Mizarel says which paths are documentation (mizarel:repo-docs --filter: extensions, excluded folders,
# file names), and only those files are fetched, one by one. The date of the last change of each file comes from the
# history of the commits, which is there. The following nights only the new commits come down.
#
# Root can read the repositories (for example with a read-only deploy key); the web user cannot. So root fetches and exports, then
# `php artisan mizarel:repo-docs` imports as the web user. The repositories, their branch and scope are in
# config/mizarel.php (repository_docs). A repository whose fetch fails gets no manifest: its documents stay as they are.
#
# Locally, for a try: MIZAREL_APP=. MIZAREL_DATA=/tmp/mizarel-data MIZAREL_WEB_USER= bash deploy/repo-docs.sh
set -uo pipefail

# Cron gives only /usr/bin:/bin, and runuser is in /usr/sbin.
export PATH="$PATH:/usr/local/sbin:/usr/local/bin:/usr/sbin:/sbin"

# A path of a repository is a path, never a pathspec with magic (`:(glob)…`).
export GIT_LITERAL_PATHSPECS=1

APP="${MIZAREL_APP:-/var/www/mizarel}"
DATA="${MIZAREL_DATA:-/var/lib/mizarel}"
WEB_USER="${MIZAREL_WEB_USER-www-data}"
REPOS="$DATA/repos"
OUT="$DATA/repo-docs"

as_web() { if [ -n "$WEB_USER" ]; then runuser -u "$WEB_USER" -- "$@"; else "$@"; fi; }

mkdir -p "$REPOS"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/out"

cd "$APP" || exit 1
as_web php artisan mizarel:repo-docs --list > "$work/list" || { echo "could not read the list of repositories"; exit 1; }

while read -r name remote branch; do
  [ -n "$name" ] || continue
  # Root runs git with what the web user printed: nothing that could be read as an option or a path.
  case "$name" in -*|.*|*..*|*/*) echo "$name: name not valid, skipped"; continue ;; esac
  case "$branch" in ""|-*|*..*) echo "$name: branch not valid, skipped"; continue ;; esac
  case "$remote" in ""|-*) echo "$name: remote not valid, skipped"; continue ;; esac
  bare="$REPOS/$name.git"

  # First time: commits and trees of one branch, no file content. Then: only what is new on that branch.
  if [ ! -d "$bare" ]; then
    timeout 600 git clone -q --bare --filter=blob:none --no-tags --single-branch --branch "$branch" -- "$remote" "$bare" 2>/dev/null \
      || { rm -rf "$bare"; timeout 600 git clone -q --bare --filter=blob:none --no-tags --single-branch -- "$remote" "$bare"; } \
      || { echo "$name: first fetch failed"; rm -rf "$bare"; continue; }
  fi

  ref="$branch"
  git -C "$bare" rev-parse -q --verify "refs/heads/$ref^{commit}" >/dev/null || ref=$(git -C "$bare" symbolic-ref --short HEAD 2>/dev/null)
  [ -n "$ref" ] || { echo "$name: no branch to read"; continue; }
  timeout 300 git -C "$bare" fetch -q --no-tags origin "+refs/heads/$ref:refs/heads/$ref" || { echo "$name: update failed, left as it was"; continue; }

  dest="$work/out/$name"
  mkdir -p "$dest/files"
  printf '%s\n' "$ref" > "$dest/branch"
  : > "$dest/manifest.tmp"

  # Only the paths Mizarel wants, all their files in one request; then each file and the date of its last commit.
  git -C "$bare" ls-tree -r --name-only "$ref" | (cd "$APP" && as_web php artisan mizarel:repo-docs --filter) > "$dest/wanted"
  ok=1
  blobs=$(while IFS= read -r path; do git -C "$bare" rev-parse -q --verify "$ref:$path"; done < "$dest/wanted")
  if [ -n "$blobs" ]; then
    # shellcheck disable=SC2086
    timeout 300 git -C "$bare" -c fetch.negotiationAlgorithm=noop fetch -q --no-tags --no-write-fetch-head --filter=blob:none origin $blobs || ok=0
  fi
  while [ "$ok" = 1 ] && IFS= read -r path; do
    case "/$path/" in */../*|//*) continue ;; esac
    blob=$(git -C "$bare" rev-parse -q --verify "$ref:$path") || continue
    mkdir -p "$dest/files/$(dirname "$path")"
    timeout 120 git -C "$bare" cat-file blob "$blob" > "$dest/files/$path" || { ok=0; break; }
    date=$(git -C "$bare" log -1 --format=%cI "$ref" -- "$path")
    printf '%s\t%s\t%s\n' "$path" "$blob" "$date" >> "$dest/manifest.tmp"
  done < "$dest/wanted"

  # Half a repository is not imported: its documents would look deleted.
  [ "$ok" = 1 ] && mv "$dest/manifest.tmp" "$dest/manifest.tsv" || echo "$name: files not fetched, left as it was"
done < "$work/list"

rm -rf "$OUT.new"
mv "$work/out" "$OUT.new"
[ -n "$WEB_USER" ] && chown -R "$WEB_USER":"$WEB_USER" "$OUT.new"
rm -rf "$OUT"
mv "$OUT.new" "$OUT"

as_web php artisan mizarel:repo-docs "$OUT"
echo "Space used: $(du -sh "$REPOS" | cut -f1) of repositories, $(du -sh "$OUT" | cut -f1) of documents."
