#ifndef PHPX_PACKAGE_H
#define PHPX_PACKAGE_H

#include <stddef.h>
#include <stdint.h>

#define PHPX_MAGIC "PHPX"
#define PHPX_VERSION 1
#define PHPX_HEADER_SIZE 72
#define PHPX_FLAG_LICENSE_REQUIRED (1 << 0)

typedef struct _phpx_package {
    uint16_t version;
    uint16_t flags;
    uint32_t min_php;
    unsigned char key_id[16];
    unsigned char file_id[16];
    unsigned char nonce[24];
    uint32_t ciphertext_len;
    const unsigned char *ciphertext;
    const unsigned char *signature;
    const unsigned char *aad;
    const unsigned char *signed_data;
    size_t signed_data_len;
} phpx_package;

int phpx_is_protected_buffer(const unsigned char *buf, size_t len, size_t *binary_offset_out);
int phpx_parse_package(const unsigned char *binary, size_t binary_len, phpx_package *pkg_out);

#endif /* PHPX_PACKAGE_H */
