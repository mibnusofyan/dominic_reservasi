#!/usr/bin/env bash
# Menerbitkan hasil `npm run build` ke branch build-assets: satu commit untuk setiap commit main yang lolos CI, dengan
# subjek "Assets for <hash commit main>". Server mengambil aset dari branch ini lewat scripts/deploy.sh dengan deploy key
# yang hanya bisa membaca, jadi server tidak perlu Node dan asetnya selalu dibangun dari kode yang sama.
#
#   bash scripts/publish-build.sh <folder build> <hash commit main>
#
# Dijalankan job publish-build di .github/workflows/ci.yml, dari salinan repositori yang bisa push ke origin.
set -euo pipefail

branch=build-assets
tmp_dir=

cleanup() {
  if [ -n "$tmp_dir" ]; then
    rm -rf -- "$tmp_dir"
  fi
}

main() {
  local build_dir=${1:?folder build belum diisi} source_commit=${2:?hash commit belum diisi}

  if [[ ! $source_commit =~ ^[0-9a-f]{40}$ ]]; then
    echo "Hash commit harus 40 karakter heksadesimal: $source_commit" >&2
    exit 1
  fi
  if [ ! -f "$build_dir/manifest.json" ]; then
    echo "manifest.json tidak ada di $build_dir" >&2
    exit 1
  fi

  build_dir=$(cd "$build_dir" && pwd)
  local git_dir index tree
  git_dir=$(git rev-parse --absolute-git-dir)
  tmp_dir=$(mktemp -d)
  trap cleanup EXIT
  # Berkas indeks belum boleh ada: git menolak berkas kosong sebagai indeks.
  index=$tmp_dir/index

  # Indeks sementara berisi isi folder build saja, sehingga isi branch persis sama dengan folder public/build.
  (cd "$build_dir" && GIT_DIR=$git_dir GIT_WORK_TREE=$build_dir GIT_INDEX_FILE=$index git add --all .)
  tree=$(GIT_INDEX_FILE=$index git write-tree)

  local parent=() status=0
  git ls-remote --exit-code --heads origin "$branch" > /dev/null || status=$?
  if [ "$status" -eq 0 ]; then
    git fetch --quiet --depth=1 origin "refs/heads/$branch"
    parent=(-p "$(git rev-parse FETCH_HEAD)")
    if [ "$(git log -1 --format=%s FETCH_HEAD)" = "Assets for $source_commit" ]; then
      echo "Aset untuk $source_commit sudah diterbitkan."
      return
    fi
  elif [ "$status" -ne 2 ]; then
    echo "Gagal membaca branch $branch di origin." >&2
    exit "$status"
  fi

  export GIT_AUTHOR_NAME=${GIT_AUTHOR_NAME:-github-actions[bot]}
  export GIT_AUTHOR_EMAIL=${GIT_AUTHOR_EMAIL:-41898282+github-actions[bot]@users.noreply.github.com}
  export GIT_COMMITTER_NAME=${GIT_COMMITTER_NAME:-$GIT_AUTHOR_NAME}
  export GIT_COMMITTER_EMAIL=${GIT_COMMITTER_EMAIL:-$GIT_AUTHOR_EMAIL}

  local commit
  commit=$(git commit-tree "$tree" "${parent[@]}" -m "Assets for $source_commit")
  git push --quiet origin "$commit:refs/heads/$branch"
  echo "Aset untuk $source_commit diterbitkan ke $branch sebagai ${commit:0:7}."
}

main "$@"
