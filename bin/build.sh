#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

npm ci
npm run build

if command -v php >/dev/null 2>&1; then
  for f in headless-wp-kit.php includes/*.php profiles/*.php; do
    php -l "$f" >/dev/null
  done
fi

rm -rf dist
mkdir -p dist/headless-wp-kit

cp -R headless-wp-kit.php includes profiles readme.txt uninstall.php LICENSE dist/headless-wp-kit/
mkdir -p dist/headless-wp-kit/assets
cp -R assets/build assets/editor.js dist/headless-wp-kit/assets/

(
  cd dist
  zip -qr headless-wp-kit.zip headless-wp-kit
)

echo "Built dist/headless-wp-kit.zip"
