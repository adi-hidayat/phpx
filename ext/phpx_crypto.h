#ifndef PHPX_CRYPTO_H
#define PHPX_CRYPTO_H

#include <stddef.h>

#define PHPX_MASTER_KEY_BYTES 32
#define PHPX_KEY_ID_BYTES 16
#define PHPX_FILE_ID_BYTES 16
#define PHPX_NONCE_BYTES 24
#define PHPX_SIGN_PK_BYTES 32
#define PHPX_SIGN_BYTES 64

int phpx_hex_decode(const char *hex, unsigned char *out, size_t out_len);

int phpx_hkdf_sha256(
    const unsigned char *ikm, size_t ikm_len,
    const unsigned char *salt, size_t salt_len,
    const unsigned char *info, size_t info_len,
    unsigned char *okm, size_t okm_len
);

int phpx_verify_ed25519(
    const unsigned char *msg, size_t msg_len,
    const unsigned char *sig,
    const unsigned char *pk
);

int phpx_aead_decrypt(
    const unsigned char *ciphertext, size_t ciphertext_len,
    const unsigned char *aad, size_t aad_len,
    const unsigned char *nonce,
    const unsigned char *key,
    unsigned char **plaintext_out, size_t *plaintext_len_out
);

#endif /* PHPX_CRYPTO_H */
