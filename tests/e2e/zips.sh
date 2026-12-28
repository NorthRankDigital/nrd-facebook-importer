#!/bin/bash
# Zips of the new version and the two old ones, each with the right folder name.
#   tests/e2e/zips.sh out_dir [ref-for-new]
set -eu
out=$(realpath "$1")
cd "$(git rev-parse --show-toplevel)"
zip() { git archive --format=zip --prefix=nrd-facebook-importer/ -o "$out/$1" "$2"; }
zip new.zip "${2:-HEAD}"
zip 2.0.1.zip 4f2fd0c
zip 1.1.9.zip ccd26a5
