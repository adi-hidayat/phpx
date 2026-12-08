#include "phpx_package.h"
#include "phpx_crypto.h"
#include <string.h>

static uint16_t read_be16(const unsigned char *p)
{
    return (uint16_t)(((uint16_t)p[0] << 8) | (uint16_t)p[1]);
}

static uint32_t read_be32(const unsigned char *p)
{
    return ((uint32_t)p[0] << 24)
         | ((uint32_t)p[1] << 16)
         | ((uint32_t)p[2] << 8)
         | ((uint32_t)p[3]);
}

int phpx_is_protected_buffer(const unsigned char *buf, size_t len, size_t *binary_offset_out)
{
    if (len >= 6 && memcmp(buf, PHPX_MAGIC, 4) == 0) {
        *binary_offset_out = 0;
        return 1;
    }

    const char *stub_prefix = "<?php /* PHPX v1 */";
    size_t prefix_len = strlen(stub_prefix);
    if (len > prefix_len + 32 && memcmp(buf, stub_prefix, prefix_len) == 0) {
        const char *marker = "__halt_compiler();";
        size_t marker_len = strlen(marker);
        size_t search_limit = len < 512 ? len : 512;
        for (size_t i = prefix_len; i + marker_len + 4 <= search_limit; i++) {
            if (memcmp(buf + i, marker, marker_len) == 0) {
                size_t offset = i + marker_len;
                if (offset + 4 <= len && memcmp(buf + offset, PHPX_MAGIC, 4) == 0) {
                    *binary_offset_out = offset;
                    return 1;
                }
            }
        }
    }

    return 0;
}

int phpx_parse_package(const unsigned char *binary, size_t binary_len, phpx_package *pkg)
{
    if (binary_len < PHPX_HEADER_SIZE + PHPX_SIGN_BYTES) {
        return 0;
    }
    if (memcmp(binary, PHPX_MAGIC, 4) != 0) {
        return 0;
    }

    pkg->version = read_be16(binary + 4);
    if (pkg->version != PHPX_VERSION) {
        return 0;
    }

    pkg->flags = read_be16(binary + 6);
    pkg->min_php = read_be32(binary + 8);
    memcpy(pkg->key_id, binary + 12, 16);
    memcpy(pkg->file_id, binary + 28, 16);
    memcpy(pkg->nonce, binary + 44, 24);
    pkg->ciphertext_len = read_be32(binary + 68);

    if ((size_t)pkg->ciphertext_len > binary_len - PHPX_HEADER_SIZE - PHPX_SIGN_BYTES) {
        return 0;
    }
    if (PHPX_HEADER_SIZE + (size_t)pkg->ciphertext_len + PHPX_SIGN_BYTES != binary_len) {
        return 0;
    }

    pkg->ciphertext = binary + PHPX_HEADER_SIZE;
    pkg->signature = binary + PHPX_HEADER_SIZE + pkg->ciphertext_len;
    pkg->aad = binary; /* 44 bytes: magic..file_id */
    pkg->signed_data = binary;
    pkg->signed_data_len = PHPX_HEADER_SIZE + (size_t)pkg->ciphertext_len;

    return 1;
}
