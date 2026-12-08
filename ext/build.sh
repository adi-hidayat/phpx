#!/usr/bin/env bash
set -euo pipefail

EXT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

build_for_image() {
    local php_ver="$1"
    local image="$2"
    local out_dir="${EXT_DIR}/build/php${php_ver}"

    echo "==> Building phpx.so for PHP ${php_ver} using ${image}..."
    mkdir -p "${out_dir}"

    podman run --rm \
        -v "${EXT_DIR}:/src" \
        "${image}" \
        sh -c "
            set -e
            apk add --no-cache gcc g++ make autoconf libc-dev libsodium-dev >/dev/null
            mkdir -p /tmp/phpx-build && cd /tmp/phpx-build
            cp /src/*.c /src/*.h /src/config.m4 /tmp/phpx-build/
            phpize
            ./configure --enable-phpx
            make -j\$(nproc)
            cp modules/phpx.so /src/build/php${php_ver}/phpx.so
        "
    echo "==> Built: ${out_dir}/phpx.so"
}

build_for_image "85" "localhost/lerd-php85-fpm:local"
build_for_image "84" "localhost/lerd-php84-fpm:local"
