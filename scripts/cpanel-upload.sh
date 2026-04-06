#!/usr/bin/env bash
set -euo pipefail

usage() {
  cat <<'TXT'
Usage:
  scripts/cpanel-upload.sh <remote_subdir|abs_remote_dir> <local_file_1> [local_file_2 ...]

Examples:
  scripts/cpanel-upload.sh zener-ftth-pmo public/zener-ftth-pmo/index.html public/zener-ftth-pmo/app.js
  scripts/cpanel-upload.sh /home/mapsigcl/public_html/aplicaciones/zener-ftth-pmo/api public/zener-ftth-pmo/api/index.php

Environment file:
  .cpanel.deploy.env (copy from .cpanel.deploy.env.example)
TXT
}

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
  usage
  exit 0
fi

if [[ $# -lt 2 ]]; then
  usage
  exit 1
fi

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="${CPANEL_ENV_FILE:-${ROOT_DIR}/.cpanel.deploy.env}"
if [[ ! -f "${ENV_FILE}" ]]; then
  echo "Missing env file: ${ENV_FILE}"
  echo "Create it from: ${ROOT_DIR}/.cpanel.deploy.env.example"
  exit 1
fi

# shellcheck source=/dev/null
source "${ENV_FILE}"

for cmd in curl jq; do
  if ! command -v "${cmd}" >/dev/null 2>&1; then
    echo "Missing dependency: ${cmd}"
    exit 1
  fi
done

: "${CPANEL_HOST:?CPANEL_HOST is required}"
: "${CPANEL_PORT:=2083}"
: "${CPANEL_USER:?CPANEL_USER is required}"
: "${CPANEL_AUTH_TYPE:=token}"
: "${CPANEL_BASE_DIR:?CPANEL_BASE_DIR is required}"

AUTH_ARGS=()
if [[ "${CPANEL_AUTH_TYPE}" == "token" ]]; then
  : "${CPANEL_API_TOKEN:?CPANEL_API_TOKEN is required for token auth}"
  AUTH_ARGS+=(-H "Authorization: cpanel ${CPANEL_USER}:${CPANEL_API_TOKEN}")
elif [[ "${CPANEL_AUTH_TYPE}" == "basic" ]]; then
  : "${CPANEL_PASSWORD:?CPANEL_PASSWORD is required for basic auth}"
  AUTH_ARGS+=(-u "${CPANEL_USER}:${CPANEL_PASSWORD}")
else
  echo "Invalid CPANEL_AUTH_TYPE: ${CPANEL_AUTH_TYPE} (use token|basic)"
  exit 1
fi

TARGET_INPUT="$1"
shift

if [[ "${TARGET_INPUT}" = /* ]]; then
  TARGET_DIR="${TARGET_INPUT}"
else
  TARGET_DIR="${CPANEL_BASE_DIR%/}/${TARGET_INPUT#/}"
fi

FORM_ARGS=(-F "dir=${TARGET_DIR}" -F "overwrite=1")
i=1
for local_file in "$@"; do
  if [[ ! -f "${local_file}" ]]; then
    echo "Local file not found: ${local_file}"
    exit 1
  fi
  FORM_ARGS+=(-F "file-${i}=@${local_file}")
  i=$((i + 1))
done

API_URL="https://${CPANEL_HOST}:${CPANEL_PORT}/execute/Fileman/upload_files"

echo "Uploading $((i - 1)) file(s) to: ${TARGET_DIR}"
curl -sS --fail-with-body -m 180 \
  "${AUTH_ARGS[@]}" \
  "${FORM_ARGS[@]}" \
  "${API_URL}" \
  | jq
