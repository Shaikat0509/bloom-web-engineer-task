#!/bin/sh
# Set up a fresh local site: start the containers, install WordPress, activate the plugin and theme,
# and create the Get Started page. Run it once, from the repo root:  sh dev/setup.sh
set -e

URL="${SITE_URL:-http://localhost:8090}"
wp() { docker compose run --rm -T cli wp "$@"; }

docker compose up -d
echo "Waiting for WordPress to copy its files..."
tries=0
until docker compose exec -T wordpress test -f /var/www/html/wp-config.php; do
	tries=$((tries + 1))
	[ "$tries" -lt 60 ] || { echo "WordPress didn't start. See: docker compose logs wordpress" >&2; exit 1; }
	sleep 2
done

if wp core is-installed 2>/dev/null; then
	echo "WordPress is already installed here. Nothing was changed."
	exit 0
fi

# WP-CLI creates a random admin password and prints it below.
wp core install --url="$URL" --title="Bloom Home Services" --admin_user=admin --admin_email=admin@example.com --skip-email
wp option update timezone_string Australia/Sydney
wp rewrite structure '/%postname%/'
wp plugin activate bloom-intake
wp theme activate bloom
wp post create --post_type=page --post_status=publish --post_title="Get Started" --post_name=get-started \
	--post_content='<!-- wp:shortcode -->[bloom_intake]<!-- /wp:shortcode -->'

echo
echo "Ready: $URL/get-started/   (admin user: admin, password printed above)"
