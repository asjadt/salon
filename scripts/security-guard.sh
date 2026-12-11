#!/usr/bin/env bash
set -euo pipefail

REPO_ROOT="$(git rev-parse --show-toplevel)"
cd "$REPO_ROOT"

MODE="${1:---all}"
FAILURES=0

fail() {
  echo "[SECURITY GUARD FAIL] $1" >&2
  FAILURES=$((FAILURES + 1))
}

if [[ "$MODE" == "--staged" ]]; then
  mapfile -t TARGET_FILES < <(git diff --cached --name-only --diff-filter=ACMR)
else
  mapfile -t TARGET_FILES < <(git ls-files)
fi

# 1. Verify CODEOWNERS presence and required ownership rules
if [[ ! -f ".github/CODEOWNERS" ]]; then
  fail "Missing .github/CODEOWNERS file."
else
  if ! grep -Eq '^\*[[:space:]]+@asjadt[[:space:]]+@ronymia([[:space:]]*)$' .github/CODEOWNERS; then
    fail ".github/CODEOWNERS must define default owners: '* @asjadt @ronymia'."
  fi
  for sensitive_rule in '/.github/' '/.githooks/' '/scripts/' '/config/' '/routes/' '/composer.json' '/package.json'; do
    if ! grep -Eq "^${sensitive_rule}[[:space:]]+@ronymia([[:space:]]*)$" .github/CODEOWNERS; then
      fail ".github/CODEOWNERS must restrict '${sensitive_rule}' exclusively to @ronymia."
    fi
  done
fi

# 2. Check for forbidden sensitive, dump, archive, IDE auto-run, or webshell files
for file in "${TARGET_FILES[@]}"; do
  [[ -z "$file" ]] && continue

  case "$file" in
    .vscode/*|*/.vscode/*)
      fail "Forbidden .vscode configuration file detected: $file"
      ;;
    *.sql|*.sql.gz|*.dump|*.sqlite)
      fail "Forbidden database dump file detected: $file"
      ;;
    *.zip|*.tar|*.tar.gz|*.tgz|*.rar|*.7z|*.bak)
      fail "Forbidden archive/backup file detected: $file"
      ;;
    .env|.env.*|*/.env|*/.env.*)
      if [[ "$file" != ".env.example" ]]; then
        fail "Forbidden environment secret file detected: $file"
      fi
      ;;
    error_log|*/error_log|*.log|info.txt)
      fail "Forbidden log or credential note file detected: $file"
      ;;
    *.pem|*.key|*.p12|*.pfx)
      fail "Forbidden private key/certificate file detected: $file"
      ;;
    public/*.php|public/*.phtml|public/*.phar|public/*.sh|public/*.py|public/*.pl|public/*.cgi)
      if [[ "$file" != "public/index.php" ]]; then
        fail "Forbidden executable/script inside public/: $file"
      fi
      ;;
  esac
done

# 3. Supply-chain guard on package.json, package-lock.json, and composer.lock
if [[ -f "package.json" ]]; then
  if grep -iEq '"(preinstall|install|postinstall|prepublish)"[[:space:]]*:' package.json; then
    fail "Suspicious npm install lifecycle hook found in package.json."
  fi
fi

if [[ -f "package-lock.json" ]]; then
  bad_npm_urls="$(grep '"resolved"' package-lock.json | grep -v 'https://registry.npmjs.org/' || true)"
  if [[ -n "$bad_npm_urls" ]]; then
    fail "Non-npmjs registry URL detected in package-lock.json: $bad_npm_urls"
  fi
fi

if [[ -f "composer.lock" ]] && command -v jq >/dev/null 2>&1; then
  bad_composer_urls="$(jq -r '(.packages[]?, .["packages-dev"][]?) | .dist.url // empty' composer.lock | grep -v '^https://api\.github\.com/repos/' || true)"
  if [[ -n "$bad_composer_urls" ]]; then
    fail "Non-GitHub dist URL detected in composer.lock: $bad_composer_urls"
  fi
fi

# 4. Scan tracked/staged source & config files for leaked secrets and backdoor primitives
SCAN_FILES=()
for file in "${TARGET_FILES[@]}"; do
  [[ -z "$file" || ! -f "$file" ]] && continue
  case "$file" in
    scripts/security-guard.sh|.github/workflows/security-guard.yml|composer.lock|package-lock.json|storage/api-docs/*|storage/framework/disposable_domains.json|public/*_gallery/*|public/user_image/*|public/garage_background_image/*|public/temporary_files/*)
      continue
      ;;
    *)
      SCAN_FILES+=("$file")
      ;;
  esac
done

if [[ "${#SCAN_FILES[@]}" -gt 0 ]]; then
  secret_hits="$(grep -nIE '(sk_live_[0-9a-zA-Z]{16,}|rk_live_[0-9a-zA-Z]{16,}|whsec_[0-9a-zA-Z]{16,}|AKIA[0-9A-Z]{16}|-----BEGIN (RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----|mysqldump[[:space:]].*-p)' "${SCAN_FILES[@]}" || true)"
  if [[ -n "$secret_hits" ]]; then
    fail "Potential hardcoded secret or credential detected:\n$secret_hits"
  fi

  backdoor_hits="$(grep -nIE '(\beval[[:space:]]*\(|\bshell_exec[[:space:]]*\(|\bpassthru[[:space:]]*\(|\bproc_open[[:space:]]*\(|\bpopen[[:space:]]*\(|\bpcntl_exec[[:space:]]*\(|\bsystem[[:space:]]*\(|\bcreate_function[[:space:]]*\(|\bgzinflate[[:space:]]*\(|\bgzuncompress[[:space:]]*\(|\bstr_rot13[[:space:]]*\(|child_process|new[[:space:]]+Function[[:space:]]*\(|\\x[0-9a-fA-F]{2}\\x[0-9a-fA-F]{2}\\x[0-9a-fA-F]{2})' "${SCAN_FILES[@]}" || true)"
  if [[ -n "$backdoor_hits" ]]; then
    fail "Dangerous execution or obfuscation primitive detected:\n$backdoor_hits"
  fi
fi

if [[ "$FAILURES" -gt 0 ]]; then
  echo "Security guard detected $FAILURES violation(s)." >&2
  exit 1
fi

echo "[SECURITY GUARD OK] Repository passed all security checks ($MODE)."
