# PHPX — PHP Source Code Protection & Native Loader

PHPX is a modular PHP source code protection suite featuring an AST-aware obfuscator, AEAD + Ed25519 package encoder, offline license manager, web dashboard, CLI (`bin/phpx`), and a native C PHP extension loader (`phpx.so`).

## Features

- **Project Scanner & Protection Policy**: Detects PHP frameworks and recommends per-file protection modes (`encrypt`, `obfuscate`, `preserve`, `exclude`) with override support.
- **Layered Protection**: Optional AST-based obfuscation (`nikic/php-parser`) before authenticated encryption (`sodium` AEAD) and Ed25519 package signing.
- **Native C Loader (`phpx.so`)**: Executes encrypted PHPX payloads directly inside PHP without writing decrypted source files to disk. Prebuilt binaries for PHP 8.4 and 8.5 are available in `ext/build/` and downloadable from the Web UI.
- **Key Manager**: Generates isolated encryption + signing key profiles stored in `storage/keys/` and exports server-safe `php.ini` directives (never exposing private signing keys).
- **Offline License Manager**: Issues and verifies Ed25519-signed `.lic` files with domain binding (including wildcard domains), expiration dates, and grace periods.
- **Web UI & CLI**: Full-featured web dashboard (`public/index.php`) with Light/Dark mode, directory browser, extension downloader, and multi-language docs, plus a Symfony Console CLI (`bin/phpx`).

## Requirements

- PHP `^8.3`
- PHP Extensions: `ext-sodium`, `ext-json`
- Composer dependencies (`nikic/php-parser`, `symfony/console`)

## Distribution Strategies

PHPX supports three distribution strategies using the same PHPX v1 encrypted package format:

### A. Native Extension (`native`)
- Uses the compiled C extension (`phpx.so`) via the PHP extension API (`zend_compile_file`).
- Supports Linux `x86_64` and `ARM64`.
- Requires installing `phpx.so` and configuring `php.ini` on the target server.
- Ideal for VPS, dedicated servers, and managed infrastructure with root/provider support.

### B. Pure PHP Runtime (`pure_php`)
- Decodes and executes packages using a bundled Pure PHP runtime (`_phpx/runtime.php`) powered by `ext-sodium`.
- Requires **no** C extension installation.
- Works on most shared hosting environments running PHP 8.3+.
- Protection is more limited than the native extension because decoding runs in PHP userland.

### C. Hybrid Runtime (`hybrid`)
- Uses the native `phpx.so` extension as the primary runtime when loaded.
- Automatically falls back to the bundled Pure PHP runtime (`_phpx/runtime.php`) on shared hosting where `phpx.so` is unavailable.
- Uses the exact same encrypted PHPX v1 binary format; effective protection level depends on the active runtime.

## Quick Start

```bash
composer install
```

### Run Tests

```bash
./vendor/bin/phpunit
```

### Web Dashboard

Serve the `public/` directory (e.g. via Lerd at `http://phpx.test` or PHP's built-in server):

```bash
php -S 127.0.0.1:8080 -t public
```

Open the dashboard to:
1. **Key Manager**: Create an encryption & signing key profile.
2. **Encode Project**: Scan your PHP project, review/override file modes, and build the protected output directory.
3. **License Manager**: Generate and verify offline `.lic` files.
4. **Inspect & Verify**: Verify AEAD integrity of a build directory or inspect a single protected file.
5. **Extensions**: Download prebuilt `phpx.so` binaries for PHP 8.4 / 8.5.
6. **Docs**: Read in-app documentation in 6 languages (`ID`, `EN`, `TH`, `JA`, `ZH`, `ES`).

### Screenshots

#### Encode Project (Dark & Light Mode)
![Encode Project (Dark Mode)](docs/screenshots/encode.png)
![Encode Project (Light Mode)](docs/screenshots/encode-light.png)

#### Key Manager
![Key Manager](docs/screenshots/keys.png)

#### License Manager
![License Manager](docs/screenshots/license.png)

#### Inspect & Verify
![Inspect & Verify](docs/screenshots/inspect.png)

#### Extensions (Prebuilt `phpx.so` Downloads)
![Extensions](docs/screenshots/extensions.png)

#### In-App Documentation
![In-App Docs](docs/screenshots/docs.png)

#### System & Extension Status
![System Status](docs/screenshots/status.png)

## CLI Usage (`bin/phpx`)

```bash
# 1. Create a key profile
php bin/phpx keygen my-app --description="Production key"

# 2. Analyze a project
php bin/phpx analyze /path/to/project

# 3. Inspect protection plan
php bin/phpx plan /path/to/project

# 4. Encode & validate build (strategy: native | pure_php | hybrid)
php bin/phpx encode /path/to/project /path/to/project-dist --key=my-app --strategy=hybrid

# 5. Verify build directory
php bin/phpx verify /path/to/project-dist

# 6. Inspect a single protected file
php bin/phpx inspect /path/to/project-dist/src/Example.php

# 7. Create & check an offline license
php bin/phpx license:create my-app --customer="Acme" --domains="app.example.com" --expires="+1 year" --grace=7 --out=/path/to/license.lic
php bin/phpx license:check /path/to/license.lic --domain="app.example.com"
```

## Native Extension (`phpx.so`)

### Build from Source

```bash
bash ext/build.sh
```

Or compile manually for your target PHP installation:

```bash
cd ext
phpize
./configure --enable-phpx
make -j$(nproc)
```

### `php.ini` Configuration

Export the exact directives for your key profile from the Web UI (**Key Manager -> Loader Config**) or `bin/phpx keygen`:

```ini
extension=/path/to/phpx.so
phpx.master_key=<hex>
phpx.public_key=<hex>
phpx.license_public_key=<hex>
; phpx.license_file=/path/to/license.lic
```

Verify the extension is loaded:

```bash
php -m | grep phpx
```

## License

MIT
