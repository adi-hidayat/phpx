#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include "ext/standard/info.h"
#include "zend_compile.h"
#include "zend_exceptions.h"

#include "php_phpx.h"
#include "phpx_crypto.h"
#include "phpx_package.h"
#include "phpx_license.h"

#include <sodium.h>
#include <stdio.h>
#include <string.h>

ZEND_DECLARE_MODULE_GLOBALS(phpx)

static zend_op_array *(*original_compile_file)(zend_file_handle *file_handle, int type) = NULL;

typedef struct _phpx_mem_stream {
    unsigned char *buf;
    size_t len;
    size_t pos;
} phpx_mem_stream;

static size_t phpx_mem_fsizer(void *handle)
{
    return ((phpx_mem_stream *)handle)->len;
}

static ssize_t phpx_mem_reader(void *handle, char *buf, size_t len)
{
    phpx_mem_stream *s = (phpx_mem_stream *)handle;
    size_t avail = s->len - s->pos;
    size_t to_read = len < avail ? len : avail;
    if (to_read > 0) {
        memcpy(buf, s->buf + s->pos, to_read);
        s->pos += to_read;
    }
    return (ssize_t)to_read;
}

static void phpx_mem_closer(void *handle)
{
    phpx_mem_stream *s = (phpx_mem_stream *)handle;
    if (s->buf) {
        sodium_memzero(s->buf, s->len);
        efree(s->buf);
        s->buf = NULL;
    }
    efree(s);
}

PHP_INI_BEGIN()
    STD_PHP_INI_ENTRY("phpx.master_key", "", PHP_INI_SYSTEM, OnUpdateString, master_key, zend_phpx_globals, phpx_globals)
    STD_PHP_INI_ENTRY("phpx.public_key", "", PHP_INI_SYSTEM, OnUpdateString, public_key, zend_phpx_globals, phpx_globals)
    STD_PHP_INI_ENTRY("phpx.license_file", "", PHP_INI_SYSTEM, OnUpdateString, license_file, zend_phpx_globals, phpx_globals)
    STD_PHP_INI_ENTRY("phpx.license_public_key", "", PHP_INI_SYSTEM, OnUpdateString, license_public_key, zend_phpx_globals, phpx_globals)
    STD_PHP_INI_ENTRY("phpx.key_dir", "", PHP_INI_SYSTEM, OnUpdateString, key_dir, zend_phpx_globals, phpx_globals)
PHP_INI_END()

static zend_op_array *phpx_compile_file(zend_file_handle *file_handle, int type)
{
    if (!file_handle || !file_handle->filename) {
        return original_compile_file(file_handle, type);
    }

    const char *filename = ZSTR_VAL(file_handle->filename);
    FILE *fp = VCWD_FOPEN(filename, "rb");
    if (!fp) {
        return original_compile_file(file_handle, type);
    }

    unsigned char probe[512];
    size_t probe_len = fread(probe, 1, sizeof(probe), fp);
    size_t binary_offset = 0;

    if (!phpx_is_protected_buffer(probe, probe_len, &binary_offset)) {
        fclose(fp);
        return original_compile_file(file_handle, type);
    }

    /* Read full protected file */
    fseek(fp, 0, SEEK_END);
    long file_size = ftell(fp);
    fseek(fp, 0, SEEK_SET);

    if (file_size <= 0 || (size_t)file_size <= binary_offset) {
        fclose(fp);
        zend_error(E_ERROR, "PHPX: Invalid protected file '%s'", filename);
        return NULL;
    }

    unsigned char *file_buf = (unsigned char *)emalloc((size_t)file_size);
    if (fread(file_buf, 1, (size_t)file_size, fp) != (size_t)file_size) {
        fclose(fp);
        efree(file_buf);
        zend_error(E_ERROR, "PHPX: Failed to read protected file '%s'", filename);
        return NULL;
    }
    fclose(fp);

    phpx_package pkg;
    if (!phpx_parse_package(file_buf + binary_offset, (size_t)file_size - binary_offset, &pkg)) {
        efree(file_buf);
        zend_error(E_ERROR, "PHPX: Corrupted or unsupported package format in '%s'", filename);
        return NULL;
    }

    unsigned char pk[PHPX_SIGN_PK_BYTES];
    unsigned char master_key[PHPX_MASTER_KEY_BYTES];
    if (!phpx_hex_decode(PHPX_G(public_key), pk, sizeof(pk)) ||
        !phpx_hex_decode(PHPX_G(master_key), master_key, sizeof(master_key))) {
        sodium_memzero(master_key, sizeof(master_key));
        efree(file_buf);
        zend_error(E_ERROR, "PHPX: Runtime keys (phpx.master_key / phpx.public_key) not configured.");
        return NULL;
    }

    if (!phpx_verify_ed25519(pkg.signed_data, pkg.signed_data_len, pkg.signature, pk)) {
        sodium_memzero(master_key, sizeof(master_key));
        efree(file_buf);
        zend_error(E_ERROR, "PHPX: Digital signature verification failed for '%s'", filename);
        return NULL;
    }

    if (pkg.flags & PHPX_FLAG_LICENSE_REQUIRED) {
        const char *lic_err = NULL;
        if (!phpx_validate_license(PHPX_G(license_file), PHPX_G(license_public_key), &lic_err)) {
            sodium_memzero(master_key, sizeof(master_key));
            efree(file_buf);
            zend_error(E_ERROR, "PHPX License Error: %s", lic_err ? lic_err : "Invalid license");
            return NULL;
        }
    }

    unsigned char dek[PHPX_MASTER_KEY_BYTES];
    if (!phpx_hkdf_sha256(
            master_key, sizeof(master_key),
            pkg.file_id, sizeof(pkg.file_id),
            (const unsigned char *)"phpx-v1-file-key", 16,
            dek, sizeof(dek))) {
        sodium_memzero(master_key, sizeof(master_key));
        sodium_memzero(dek, sizeof(dek));
        efree(file_buf);
        zend_error(E_ERROR, "PHPX: Key derivation failed.");
        return NULL;
    }
    sodium_memzero(master_key, sizeof(master_key));

    unsigned char *plaintext = NULL;
    size_t plaintext_len = 0;
    if (!phpx_aead_decrypt(
            pkg.ciphertext, pkg.ciphertext_len,
            pkg.aad, 44,
            pkg.nonce, dek,
            &plaintext, &plaintext_len)) {
        sodium_memzero(dek, sizeof(dek));
        efree(file_buf);
        zend_error(E_ERROR, "PHPX: Decryption or integrity check failed for '%s'", filename);
        return NULL;
    }

    sodium_memzero(dek, sizeof(dek));
    efree(file_buf);

    /* Compile in-memory via ZEND_HANDLE_STREAM so __FILE__, __DIR__, and stack traces work identically */
    phpx_mem_stream *ms = (phpx_mem_stream *)emalloc(sizeof(phpx_mem_stream));
    ms->buf = plaintext;
    ms->len = plaintext_len;
    ms->pos = 0;

    zend_file_handle mem_handle;
    memset(&mem_handle, 0, sizeof(mem_handle));
    mem_handle.type = ZEND_HANDLE_STREAM;
    mem_handle.filename = zend_string_copy(file_handle->filename);
    mem_handle.opened_path = file_handle->opened_path ? zend_string_copy(file_handle->opened_path) : NULL;
    mem_handle.primary_script = file_handle->primary_script;
    mem_handle.handle.stream.handle = ms;
    mem_handle.handle.stream.isatty = 0;
    mem_handle.handle.stream.reader = phpx_mem_reader;
    mem_handle.handle.stream.fsizer = phpx_mem_fsizer;
    mem_handle.handle.stream.closer = phpx_mem_closer;

    zend_op_array *op_array = original_compile_file(&mem_handle, type);

    zend_destroy_file_handle(&mem_handle);

    return op_array;
}

PHP_FUNCTION(phpx_loader_version)
{
    ZEND_PARSE_PARAMETERS_NONE();
    RETURN_STRING(PHP_PHPX_VERSION);
}

PHP_FUNCTION(phpx_is_protected)
{
    char *path = NULL;
    size_t path_len = 0;
    ZEND_PARSE_PARAMETERS_START(1, 1)
        Z_PARAM_STRING(path, path_len)
    ZEND_PARSE_PARAMETERS_END();

    FILE *fp = VCWD_FOPEN(path, "rb");
    if (!fp) {
        RETURN_FALSE;
    }
    unsigned char probe[512];
    size_t n = fread(probe, 1, sizeof(probe), fp);
    fclose(fp);
    size_t off = 0;
    RETURN_BOOL(phpx_is_protected_buffer(probe, n, &off));
}

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_phpx_loader_version, 0, 0, IS_STRING, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_phpx_is_protected, 0, 1, _IS_BOOL, 0)
    ZEND_ARG_TYPE_INFO(0, path, IS_STRING, 0)
ZEND_END_ARG_INFO()

static const zend_function_entry phpx_functions[] = {
    PHP_FE(phpx_loader_version, arginfo_phpx_loader_version)
    PHP_FE(phpx_is_protected, arginfo_phpx_is_protected)
    PHP_FE_END
};

static PHP_GINIT_FUNCTION(phpx)
{
    memset(phpx_globals, 0, sizeof(*phpx_globals));
}

PHP_MINIT_FUNCTION(phpx)
{
    if (sodium_init() < 0) {
        return FAILURE;
    }
    REGISTER_INI_ENTRIES();
    original_compile_file = zend_compile_file;
    zend_compile_file = phpx_compile_file;
    return SUCCESS;
}

PHP_MSHUTDOWN_FUNCTION(phpx)
{
    if (original_compile_file) {
        zend_compile_file = original_compile_file;
        original_compile_file = NULL;
    }
    UNREGISTER_INI_ENTRIES();
    return SUCCESS;
}

PHP_MINFO_FUNCTION(phpx)
{
    php_info_print_table_start();
    php_info_print_table_header(2, "PHPX Native Loader", "enabled");
    php_info_print_table_row(2, "Version", PHP_PHPX_VERSION);
    php_info_print_table_row(2, "Cipher", "XChaCha20-Poly1305 + Ed25519 + HKDF-SHA-256");
    php_info_print_table_end();
    DISPLAY_INI_ENTRIES();
}

zend_module_entry phpx_module_entry = {
    STANDARD_MODULE_HEADER,
    "phpx",
    phpx_functions,
    PHP_MINIT(phpx),
    PHP_MSHUTDOWN(phpx),
    NULL,
    NULL,
    PHP_MINFO(phpx),
    PHP_PHPX_VERSION,
    PHP_MODULE_GLOBALS(phpx),
    PHP_GINIT(phpx),
    NULL,
    NULL,
    STANDARD_MODULE_PROPERTIES_EX
};

#ifdef COMPILE_DL_PHPX
#ifdef ZTS
ZEND_TSRMLS_CACHE_DEFINE()
#endif
ZEND_GET_MODULE(phpx)
#endif
