#!/usr/bin/env bash
# Deploy di server: kode dari main, aset dari branch build-assets yang dibangun CI dari commit yang sama
# (scripts/publish-build.sh), dependensi PHP, migrasi, cache, dan antrean. Dijalankan dari folder project:
#
#   bash scripts/deploy.sh
#
# Berhenti sebelum mengubah apa pun bila project tidak berada di branch main, ada perubahan pada berkas yang dilacak git,
# main tidak bisa di-fast-forward, atau aset untuk commit main terbaru belum diterbitkan CI. PHP diambil dari variabel
# PHP; bawaannya PHP 8.5 CyberPanel, karena `php` di server itu adalah PHP 8.3. Keluaran setiap langkah dicatat di
# storage/logs/deploy.log, yang bisa memuat nama database, jadi isinya tidak ditempel di chat.
set -euo pipefail

main() {
  local php=${PHP:-/usr/local/lsws/lsphp85/bin/php} composer
  cd "$(dirname "${BASH_SOURCE[0]}")/.."
  cd "$(git rev-parse --show-toplevel)"

  if [ ! -x "$php" ]; then
    echo "PHP tidak ditemukan di $php. Isi variabel PHP dengan jalur PHP 8.5." >&2
    exit 1
  fi
  composer=$(command -v composer) || { echo "Composer tidak ditemukan di PATH." >&2; exit 1; }

  echo "== Memeriksa"
  git fetch --quiet origin +refs/heads/main:refs/remotes/origin/main
  if ! git fetch --quiet origin +refs/heads/build-assets:refs/remotes/origin/build-assets 2> /dev/null; then
    echo "Branch build-assets tidak bisa diambil: CI belum pernah menerbitkan aset. Tidak ada yang diubah." >&2
    exit 1
  fi

  local target assets
  target=$(git rev-parse origin/main)
  if [ "$(git symbolic-ref --quiet --short HEAD || true)" != main ]; then
    echo "Project tidak berada di branch main. Tidak ada yang diubah." >&2
    exit 1
  fi
  if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "Ada perubahan pada berkas yang dilacak git (git status). Tidak ada yang diubah." >&2
    exit 1
  fi
  if ! git merge-base --is-ancestor HEAD "$target"; then
    echo "Commit di server tidak ada di riwayat main, jadi tidak bisa di-fast-forward. Tidak ada yang diubah." >&2
    exit 1
  fi
  assets=$(git log -1 --format=%H --grep="^Assets for $target\$" origin/build-assets)
  if [ -z "$assets" ]; then
    echo "Aset untuk commit ${target:0:7} belum diterbitkan CI. Tunggu job publish-build di GitHub Actions selesai, lalu jalankan lagi. Tidak ada yang diubah." >&2
    exit 1
  fi
  echo "commit: $(git rev-parse --short HEAD) -> ${target:0:7}, aset: ${assets:0:7}"

  local log=storage/logs/deploy.log
  mkdir -p storage/logs
  printf '\n== %s deploy %s, aset %s\n' "$(date '+%F %T')" "$target" "$assets" >> "$log"

  # Aset baru disiapkan di samping folder yang sedang dipakai, lalu ditukar sesudah kode diperbarui.
  rm -rf public/build.new public/build.old
  mkdir public/build.new
  git archive "$assets" | tar -x -C public/build.new
  if [ ! -f public/build.new/manifest.json ]; then
    echo "Aset dari ${assets:0:7} tidak memuat manifest.json. Tidak ada yang diubah." >&2
    rm -rf public/build.new
    exit 1
  fi

  echo "== Memasang"
  step "kode" git merge --ff-only --quiet "$target"
  if [ -d public/build ]; then
    mv public/build public/build.old
  fi
  mv public/build.new public/build
  rm -rf public/build.old
  echo "aset: ok ($(find public/build -type f | wc -l) berkas)"
  step "dependensi PHP" "$php" "$composer" install --no-dev --optimize-autoloader --no-interaction --no-progress
  step "migrasi" "$php" artisan migrate --force --no-interaction
  step "favicon" "$php" artisan media-library:regenerate 'App\Domain\Hotel\Hotel' --only=favicon --only-missing --force --no-interaction
  step "cache" "$php" artisan optimize --no-interaction
  step "antrean" "$php" artisan queue:restart --no-interaction
  echo "== Selesai: $(git rev-parse --short HEAD)"
}

# Menjalankan satu langkah dengan keluaran ke log. Bila gagal, deploy berhenti dan langkah sesudahnya tidak dijalankan.
step() {
  local name=$1
  shift
  if "$@" >> storage/logs/deploy.log 2>&1; then
    echo "$name: ok"
  else
    echo "$name: GAGAL. Rincian ada di storage/logs/deploy.log; langkah sesudahnya tidak dijalankan." >&2
    exit 1
  fi
}

# Langkah "kode" bisa mengganti berkas ini. Bash sudah membaca kedua fungsi di atas, dan `exit` berada di baris yang sama
# dengan pemanggilan main, jadi tidak ada lagi bagian berkas yang dibaca sesudah berkas itu berubah.
main "$@"; exit
