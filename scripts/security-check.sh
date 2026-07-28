#!/usr/bin/env sh
set -eu

fail=0

check_pattern() {
    pattern=$1
    description=$2
    if git grep -nE "$pattern" -- . ':!scripts/security-check.sh' >/tmp/security-check.out 2>/dev/null; then
        echo "Security check failed: $description" >&2
        cat /tmp/security-check.out >&2
        fail=1
    fi
}

check_pattern 'BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY' 'private key material is tracked'
check_pattern 'gh[pousr]_[A-Za-z0-9]{20,}' 'possible GitHub token is tracked'
check_pattern 'AKIA[0-9A-Z]{16}' 'possible AWS access key is tracked'

if grep -Eq '^APP_KEY=.+$' .env.example; then
    echo 'Security check failed: .env.example contains a non-empty APP_KEY' >&2
    fail=1
fi

if grep -Eq '^(DB_PASSWORD|REDIS_PASSWORD)=.+$' .env.example; then
    echo 'Security check failed: .env.example contains a non-empty service password' >&2
    fail=1
fi

if git ls-files --error-unmatch .env >/dev/null 2>&1; then
    echo 'Security check failed: .env is tracked by Git' >&2
    fail=1
fi

if grep -Eq '^[[:space:]]*-[[:space:]]*"?\$\{?(DB_FORWARD_PORT|REDIS_FORWARD_PORT)' docker-compose.yml; then
    echo 'Security check failed: database or Redis host ports are published' >&2
    fail=1
fi

if [ "$fail" -ne 0 ]; then
    exit 1
fi

echo 'Security checks passed.'
