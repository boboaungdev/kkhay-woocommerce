#!/usr/bin/env bash
set -e

PLUGIN_SLUG="kkhay"
SVN_URL="https://plugins.svn.wordpress.org/${PLUGIN_SLUG}"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VERSION="$(sed -n "s/.*define('KKHAY_VERSION', '\([^']*\)').*/\1/p" "${ROOT_DIR}/kkhay.php" | head -n 1)"

if [[ -z "${VERSION}" ]]; then
  echo "ERROR: Could not read KKHAY_VERSION from ${ROOT_DIR}/kkhay.php" >&2
  exit 1
fi

TMP_DIR=$(mktemp -d /tmp/kkhay-svn-XXXXXX)

echo "==> Fetching WordPress.org SVN repository for '${PLUGIN_SLUG}' (version ${VERSION})..."
svn checkout "${SVN_URL}" "${TMP_DIR}" --depth immediates
svn update --set-depth infinity "${TMP_DIR}/trunk"

echo "==> Syncing plugin files from ${ROOT_DIR} to trunk..."
cp -r "${ROOT_DIR}/assets" \
      "${ROOT_DIR}/includes" \
      "${ROOT_DIR}/languages" \
      "${ROOT_DIR}/kkhay.php" \
      "${ROOT_DIR}/readme.txt" \
      "${ROOT_DIR}/README.md" \
      "${ROOT_DIR}/LICENSE" \
      "${TMP_DIR}/trunk/"

echo "==> Creating release tag ${VERSION}..."
rm -rf "${TMP_DIR}/tags/${VERSION}"
mkdir -p "${TMP_DIR}/tags/${VERSION}"
cp -r "${TMP_DIR}/trunk/"* "${TMP_DIR}/tags/${VERSION}/"

cd "${TMP_DIR}"
svn add "tags/${VERSION}"

echo "==> Current SVN status:"
svn status

echo "==> Submitting v${VERSION} to WordPress.org..."
svn commit -m "Release v${VERSION} with fail-closed webhook security, strict invoice verification, and event sync"

cd - > /dev/null
rm -rf "${TMP_DIR}"
echo "==> Done! Release v${VERSION} successfully submitted to https://wordpress.org/plugins/kkhay/"
