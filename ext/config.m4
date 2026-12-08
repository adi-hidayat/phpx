PHP_ARG_ENABLE([phpx],
  [whether to enable phpx native loader support],
  [AS_HELP_STRING([--enable-phpx],
    [Enable PHPX native loader support])],
  [no])

if test "$PHP_PHPX" != "no"; then
  PHP_ADD_LIBRARY(sodium, 1, PHPX_SHARED_LIBADD)
  PHP_SUBST(PHPX_SHARED_LIBADD)
  PHP_NEW_EXTENSION(phpx, phpx.c phpx_crypto.c phpx_package.c phpx_license.c, $ext_shared,, -DZEND_ENABLE_STATIC_TSRMLS_CACHE=1)
fi
