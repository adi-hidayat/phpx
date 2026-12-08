#ifndef PHPX_LICENSE_H
#define PHPX_LICENSE_H

int phpx_validate_license(
    const char *license_file,
    const char *license_public_key_hex,
    const char **error_out
);

#endif /* PHPX_LICENSE_H */
