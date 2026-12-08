#include "phpx_crypto.h"
#include "php.h"
#include <sodium.h>
#include <string.h>

int phpx_hex_decode(const char *hex, unsigned char *out, size_t out_len)
{
    size_t bin_len = 0;
    if (!hex) {
        return 0;
    }
    size_t hex_len = strlen(hex);
    if (hex_len != out_len * 2) {
        return 0;
    }
    if (sodium_hex2bin(out, out_len, hex, hex_len, NULL, &bin_len, NULL) != 0) {
        return 0;
    }
    return bin_len == out_len;
}

int phpx_hkdf_sha256(
    const unsigned char *ikm, size_t ikm_len,
    const unsigned char *salt, size_t salt_len,
    const unsigned char *info, size_t info_len,
    unsigned char *okm, size_t okm_len
)
{
    unsigned char prk[crypto_auth_hmacsha256_BYTES];
    unsigned char actual_salt[crypto_auth_hmacsha256_KEYBYTES];
    crypto_auth_hmacsha256_state state;

    memset(actual_salt, 0, sizeof(actual_salt));
    if (salt != NULL && salt_len > 0) {
        if (salt_len <= sizeof(actual_salt)) {
            memcpy(actual_salt, salt, salt_len);
        } else {
            crypto_hash_sha256(actual_salt, salt, salt_len);
        }
    }

    /* Extract: PRK = HMAC-SHA256(salt, IKM) */
    crypto_auth_hmacsha256_init(&state, actual_salt, sizeof(actual_salt));
    crypto_auth_hmacsha256_update(&state, ikm, ikm_len);
    crypto_auth_hmacsha256_final(&state, prk);

    /* Expand (single block sufficient for <= 32 bytes) */
    if (okm_len > crypto_auth_hmacsha256_BYTES) {
        sodium_memzero(prk, sizeof(prk));
        return 0;
    }

    unsigned char t[crypto_auth_hmacsha256_BYTES];
    unsigned char counter = 1;
    crypto_auth_hmacsha256_init(&state, prk, sizeof(prk));
    if (info != NULL && info_len > 0) {
        crypto_auth_hmacsha256_update(&state, info, info_len);
    }
    crypto_auth_hmacsha256_update(&state, &counter, 1);
    crypto_auth_hmacsha256_final(&state, t);

    memcpy(okm, t, okm_len);

    sodium_memzero(prk, sizeof(prk));
    sodium_memzero(t, sizeof(t));
    return 1;
}

int phpx_verify_ed25519(
    const unsigned char *msg, size_t msg_len,
    const unsigned char *sig,
    const unsigned char *pk
)
{
    return crypto_sign_ed25519_verify_detached(sig, msg, (unsigned long long)msg_len, pk) == 0;
}

int phpx_aead_decrypt(
    const unsigned char *ciphertext, size_t ciphertext_len,
    const unsigned char *aad, size_t aad_len,
    const unsigned char *nonce,
    const unsigned char *key,
    unsigned char **plaintext_out, size_t *plaintext_len_out
)
{
    if (ciphertext_len < crypto_aead_xchacha20poly1305_ietf_ABYTES) {
        return 0;
    }

    size_t max_plain = ciphertext_len - crypto_aead_xchacha20poly1305_ietf_ABYTES;
    unsigned char *buf = (unsigned char *)emalloc(max_plain + 1);
    unsigned long long actual_len = 0;

    if (crypto_aead_xchacha20poly1305_ietf_decrypt(
            buf, &actual_len,
            NULL,
            ciphertext, (unsigned long long)ciphertext_len,
            aad, (unsigned long long)aad_len,
            nonce, key) != 0) {
        sodium_memzero(buf, max_plain + 1);
        efree(buf);
        return 0;
    }

    buf[actual_len] = '\0';
    *plaintext_out = buf;
    *plaintext_len_out = (size_t)actual_len;
    return 1;
}
