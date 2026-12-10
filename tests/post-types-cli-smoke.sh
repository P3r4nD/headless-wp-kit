#!/usr/bin/env bash
set -euo pipefail

# Run inside the WordPress runtime or set WP to the full wp-cli command.
WP="${WP:-wp --path=/var/www/html}"
SCHEMA="/tmp/hwk-schema.json"

echo "== export =="
$WP hwk export-schema --file="$SCHEMA"

echo "== import =="
$WP hwk import-schema --file="$SCHEMA" --yes

echo "== rename type =="
$WP hwk rename-type hwk_museum hwk_museums --yes
$WP eval 'if ( ! post_type_exists( "hwk_museums" ) ) { exit( 1 ); }'

echo "== rename type back =="
$WP hwk rename-type hwk_museums hwk_museum --yes
$WP eval 'if ( ! post_type_exists( "hwk_museum" ) ) { exit( 1 ); }'

echo "== rename field =="
$WP hwk rename-field museum city town --yes
$WP eval '$s = get_option( "hwk_content_types" ); if ( empty( $s["types"]["museum"]["fields"]["town"] ) ) { exit( 1 ); }'

echo "== rename field back =="
$WP hwk rename-field museum town city --yes
$WP eval '$s = get_option( "hwk_content_types" ); if ( empty( $s["types"]["museum"]["fields"]["city"] ) ) { exit( 1 ); }'

rm -f "$SCHEMA"
echo "CLI SMOKE OK"
