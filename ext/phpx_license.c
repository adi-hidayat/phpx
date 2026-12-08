#include "phpx_license.h"
#include "phpx_crypto.h"
#include "php.h"
#include <sodium.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static int extract_json_string(const char *json, const char *key, char **out, size_t *out_len)
{
    char pattern[128];
    snprintf(pattern, sizeof(pattern), "\"%s\"", key);
    const char *p = strstr(json, pattern);
    if (!p) return 0;
    p += strlen(pattern);
    while (*p == ' ' || *p == '\t' || *p == ':' || *p == '\n' || *p == '\r') p++;
    if (*p != '"') return 0;
    p++;
    const char *end = strchr(p, '"');
    if (!end) return 0;
    size_t len = (size_t)(end - p);
    *out = (char *)emalloc(len + 1);
    memcpy(*out, p, len);
    (*out)[len] = '\0';
    *out_len = len;
    return 1;
}

static int extract_json_long(const char *json, const char *key, long long *out)
{
    char pattern[128];
    snprintf(pattern, sizeof(pattern), "\"%s\"", key);
    const char *p = strstr(json, pattern);
    if (!p) return 0;
    p += strlen(pattern);
    while (*p == ' ' || *p == '\t' || *p == ':' || *p == '\n' || *p == '\r') p++;
    *out = strtoll(p, NULL, 10);
    return 1;
}

int phpx_validate_license(
    const char *license_file,
    const char *license_public_key_hex,
    const char **error_out
)
{
    if (!license_file || !*license_file) {
        *error_out = "PHPX license file not configured (phpx.license_file).";
        return 0;
    }
    if (!license_public_key_hex || !*license_public_key_hex) {
        *error_out = "PHPX license public key not configured (phpx.license_public_key).";
        return 0;
    }

    unsigned char pk[PHPX_SIGN_PK_BYTES];
    if (!phpx_hex_decode(license_public_key_hex, pk, sizeof(pk))) {
        *error_out = "Invalid phpx.license_public_key hex.";
        return 0;
    }

    FILE *fp = VCWD_FOPEN(license_file, "rb");
    if (!fp) {
        *error_out = "Cannot open PHPX license file.";
        return 0;
    }
    fseek(fp, 0, SEEK_END);
    long sz = ftell(fp);
    fseek(fp, 0, SEEK_SET);
    if (sz <= 0 || sz > 1024 * 1024) {
        fclose(fp);
        *error_out = "Invalid PHPX license file size.";
        return 0;
    }

    char *lic_buf = (char *)emalloc((size_t)sz + 1);
    if (fread(lic_buf, 1, (size_t)sz, fp) != (size_t)sz) {
        fclose(fp);
        efree(lic_buf);
        *error_out = "Failed to read PHPX license file.";
        return 0;
    }
    fclose(fp);
    lic_buf[sz] = '\0';

    char *payload_raw = NULL, *sig_b64 = NULL;
    size_t payload_raw_len = 0, sig_b64_len = 0;

    if (!extract_json_string(lic_buf, "payload_raw", &payload_raw, &payload_raw_len) ||
        !extract_json_string(lic_buf, "signature", &sig_b64, &sig_b64_len)) {
        if (payload_raw) efree(payload_raw);
        if (sig_b64) efree(sig_b64);
        efree(lic_buf);
        *error_out = "Malformed PHPX license file.";
        return 0;
    }
    efree(lic_buf);

    unsigned char sig[PHPX_SIGN_BYTES];
    size_t sig_bin_len = 0;
    if (sodium_base642bin(sig, sizeof(sig), sig_b64, sig_b64_len, NULL, &sig_bin_len, NULL, sodium_base64_VARIANT_ORIGINAL) != 0 ||
        sig_bin_len != sizeof(sig)) {
        efree(payload_raw);
        efree(sig_b64);
        *error_out = "Invalid license signature encoding.";
        return 0;
    }
    efree(sig_b64);

    if (!phpx_verify_ed25519((const unsigned char *)payload_raw, payload_raw_len, sig, pk)) {
        efree(payload_raw);
        *error_out = "PHPX license signature verification failed.";
        return 0;
    }

    size_t decoded_len = 0;
    char *payload_json = (char *)emalloc(payload_raw_len + 1);
    if (sodium_base642bin((unsigned char *)payload_json, payload_raw_len, payload_raw, payload_raw_len, NULL, &decoded_len, NULL, sodium_base64_VARIANT_ORIGINAL) != 0) {
        efree(payload_raw);
        efree(payload_json);
        *error_out = "Failed to decode license payload.";
        return 0;
    }
    efree(payload_raw);
    payload_json[decoded_len] = '\0';

    long long expires_at = 0;
    long long grace_days = 0;
    extract_json_long(payload_json, "expires_at", &expires_at);
    extract_json_long(payload_json, "grace_days", &grace_days);
    efree(payload_json);

    if (expires_at > 0) {
        time_t now = time(NULL);
        long long grace_end = expires_at + (grace_days * 86400LL);
        if ((long long)now > grace_end) {
            *error_out = "PHPX license has expired.";
            return 0;
        }
    }

    return 1;
}
