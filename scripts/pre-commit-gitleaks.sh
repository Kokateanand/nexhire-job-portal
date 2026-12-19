#!/bin/sh
# NexHire Local Pre-Commit Secret Scanner Hook
# Prevents accidentally committing credentials or API keys into git

if command -v gitleaks >/dev/null 2>&1; then
    gitleaks protect --staged --verbose --config .gitleaks.toml
    EXIT_CODE=$?
    if [ $EXIT_CODE -ne 0 ]; then
        echo ""
        echo "🚨 [SECURITY ERROR] Gitleaks detected sensitive credentials in your staged changes!"
        echo "Commit aborted. Please remove hardcoded secrets and use environment variables (.env)."
        echo ""
        exit 1
    fi
else
    echo "⚠️  [NOTICE] Gitleaks binary not found on local PATH. Staged secret check skipped."
    echo "    Install gitleaks (e.g., winget install Gitleaks.Gitleaks / brew install gitleaks)"
fi
exit 0
