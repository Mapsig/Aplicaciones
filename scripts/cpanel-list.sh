#!/usr/bin/env bash
set -euo pipefail

usage() {
  cat <<'TXT'
Usage:
  scripts/cpanel-list.sh <remote_subdir|abs_remote_dir> [file|dir|all]

Examples:
  scripts/cpanel-list.sh zener-ftth-pmo file
  scripts/cpanel-list.sh zener-ftth-pmo/api file
TXT
}

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
  usage
  exit 0
fi

if [[ $# -lt 1 ]]; then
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
MODE="${2:-all}"
if [[ "${TARGET_INPUT}" = /* ]]; then
  TARGET_DIR="${TARGET_INPUT}"
else
  TARGET_DIR="${CPANEL_BASE_DIR%/}/${TARGET_INPUT#/}"
fi

TYPE_PARAM=""
case "${MODE}" in
  file) TYPE_PARAM="&types=file" ;;
  dir) TYPE_PARAM="&types=dir" ;;
  all) TYPE_PARAM="" ;;
  *)
    echo "Invalid mode: ${MODE} (use file|dir|all)"
    exit 1
    ;;
esac

API_URL="https://${CPANEL_HOST}:${CPANEL_PORT}/execute/Fileman/list_files"
ENCODED_DIR="$(jq -nr --arg v "${TARGET_DIR}" '$v|@uri')"
QUERY="dir=${ENCODED_DIR}&show_hidden=0${TYPE_PARAM}"

curl -sS --fail-with-body -m 90 \
  "${AUTH_ARGS[@]}" \
  "${API_URL}?${QUERY}" \
  | jq
