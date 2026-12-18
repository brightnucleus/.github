#!/usr/bin/env bash
# Resolve in a fresh checkout. This replaces any local lock and vendor tree.
set -euo pipefail

[[ -s composer.json ]] || { echo "Missing or empty composer.json" >&2; exit 1; }
php -r '
    echo "PHP ", PHP_VERSION, " at ", PHP_BINARY, "\n";
    if (getenv("BN_PHP") !== PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION) {
        fwrite(STDERR, "Unexpected PHP version. Check BN_PHP.\n");
        exit(1);
    }
    foreach (explode(",", getenv("BN_EXTENSIONS")) as $name) {
        if (trim($name) !== "" && !extension_loaded(trim($name))) {
            fwrite(STDERR, "Missing PHP extension $name\n");
            exit(1);
        }
    }
'
args=(--prefer-stable --prefer-dist --no-progress)
case "$BN_MODE" in
    current|coverage) ;;
    lowest) args+=(--prefer-lowest) ;;
    *) echo "Invalid dependency mode $BN_MODE" >&2; exit 1 ;;
esac
while IFS= read -r constraint; do
    [[ -z "$constraint" ]] && continue
    [[ "$constraint" =~ ^[a-z0-9._-]+/[a-z0-9._-]+:.+$ ]] || {
        echo "Expected a package:constraint in BN_TEST_TOOLS" >&2
        exit 1
    }
    args+=("--with=$constraint")
done <<< "$BN_TEST_TOOLS"

composer_flags=(--no-interaction --no-plugins --no-scripts)
composer --version
composer "${composer_flags[@]}" update "${args[@]}"
composer "${composer_flags[@]}" check-platform-reqs
