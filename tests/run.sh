#!/bin/sh
# Executa PHPUnit dins WordPress Playground. Ús: tests/run.sh [fitxer de proves]
set -e
dir=$(cd "$(dirname "$0")/.." && pwd)
phar="$dir/tests/phpunit.phar"
[ -f "$phar" ] || curl -fsSL -o "$phar" https://phar.phpunit.de/phpunit-10.5.phar
p=/wordpress/wp-content/plugins/envelat-gestio
agenda=${ENVELAT_AGENDA:-$dir/../lliure}
if [ -n "$1" ]; then set -- --bootstrap "$p/tests/bootstrap.php" --no-configuration --do-not-cache-result --fail-on-warning "$p/$1"
else set -- -c "$p/tests/phpunit.xml"; fi
exec npx -y @wp-playground/cli@latest php \
	--mount="$dir:$p" --mount="$agenda:/wordpress/wp-content/plugins/envelat" --php="${ENVELAT_PHP:-8.1}" --wp="${ENVELAT_WP:-6.5}" --verbosity=quiet \
	-- "$p/tests/phpunit.phar" "$@"
