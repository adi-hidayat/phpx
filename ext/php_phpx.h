#ifndef PHP_PHPX_H
#define PHP_PHPX_H

extern zend_module_entry phpx_module_entry;
#define phpext_phpx_ptr &phpx_module_entry

#define PHP_PHPX_VERSION "1.0.0"

ZEND_BEGIN_MODULE_GLOBALS(phpx)
    char *master_key;
    char *public_key;
    char *license_file;
    char *license_public_key;
    char *key_dir;
ZEND_END_MODULE_GLOBALS(phpx)

ZEND_EXTERN_MODULE_GLOBALS(phpx)

#define PHPX_G(v) ZEND_MODULE_GLOBALS_ACCESSOR(phpx, v)

#endif /* PHP_PHPX_H */
