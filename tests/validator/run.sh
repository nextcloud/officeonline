#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs Microsoft's WOPI validator against a running Nextcloud with this app enabled
# and no wopi_allowlist set, then compares the result with known-failures.txt.
#
# Frozen copy of nextcloud/office's validator setup (https://github.com/nextcloud/office/pull/259),
# which is the maintained version. Not kept in sync, as officeonline retires along with OOS.
#
# Needs Docker. Environment:
#   OFFICEONLINE_IT_CONTAINER   run against the Nextcloud in this container instead of
#                               this host
#   OFFICEONLINE_APP_DIR        the app inside that container
#                               (default /var/www/html/apps/officeonline)
#   OFFICEONLINE_TEST_BASE_URL  the URL the server answers on (default http://localhost)
#   NEXTCLOUD_ROOT              the server checkout (default /var/www/html)
# Extra arguments go to the validator, e.g. -g Locks or -n <test name>.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

base_url="${OFFICEONLINE_TEST_BASE_URL:-http://localhost}"
image=officeonline-wopi-validator
# Tests passing today. A test whose feature CheckFileInfo stops advertising is skipped,
# not failed, so this catches that. Raise it when more tests pass.
min_passed=33

app_php() {
	if [ -z "${OFFICEONLINE_IT_CONTAINER:-}" ]; then
		php "$@"
		return
	fi
	docker exec -i -u www-data -w "${OFFICEONLINE_APP_DIR:-/var/www/html/apps/officeonline}" \
		-e "OFFICEONLINE_TEST_BASE_URL=$base_url" -e "NEXTCLOUD_ROOT=${NEXTCLOUD_ROOT:-/var/www/html}" \
		"$OFFICEONLINE_IT_CONTAINER" php "$@"
}

docker build -q -t "$image" tests/validator >/dev/null

file_and_token="$(app_php tests/validator/setup.php)"
read -r file_id token <<<"$file_and_token"

# The validator reaches the server as the tests do: on this host, or inside the container.
network=host
if [ -n "${OFFICEONLINE_IT_CONTAINER:-}" ]; then
	network="container:$OFFICEONLINE_IT_CONTAINER"
fi

# Exits non-zero on any failure or skip; known-failures.txt decides instead.
output="$(docker run --rm --memory 512m --network "$network" "$image" \
	-w "$base_url/index.php/apps/officeonline/wopi/files/$file_id" -t "$token" -l 0 "$@" || true)"
echo "$output"
echo

# A partial run (-g, -n) has nothing to compare against.
if [ $# -gt 0 ]; then
	exit 0
fi
app_php tests/validator/compare.php tests/validator/known-failures.txt "$min_passed" <<<"$output"
