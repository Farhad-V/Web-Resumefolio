#!/bin/bash
# Synthetic source-safety regression; no database or real secret files are used.
set -e
cd "$(dirname "$0")/.."
cat() { printf '%064d' 0; }
mysql() { command cat >/dev/null; }
root_password=caller_sentinel
for target in resumefolio_core_test:rf_core_test projectforge_test:rf_forge_test; do
    TEST_DB_DATABASE=${target%:*}
    TEST_DB_USERNAME=${target#*:}
    set +u
    source docker/init-test-database.sh
    case $- in *u*) echo 'Initializer leaked nounset into caller.' >&2; exit 1 ;; esac
    test "$root_password" = caller_sentinel
done
if (TEST_DB_DATABASE=unexpected; source docker/init-test-database.sh); then
    echo 'Initializer accepted an unexpected test target.' >&2
    exit 1
fi
echo 'Database initializer source-safety and target guard passed.'
