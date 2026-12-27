#!/bin/bash
# =====================================================================
# TaskBoard REGRESSION TEST: run EVERY test after a change.
#
#   bash tests/regression.sh
#
# 1. Unit tests   (tests/run_tests.php)  - single functions, no database
# 2. System tests (tests/system_test.sh) - whole features over real HTTP
#
# If anything that used to work is now broken, a test fails here.
# =====================================================================
cd "$(dirname "$0")/.." || exit 1
PHP=/Applications/XAMPP/xamppfiles/bin/php

echo "################ 1. UNIT TESTS ################"
$PHP tests/run_tests.php; UNIT=$?

echo
echo "################ 2. SYSTEM TESTS ##############"
bash tests/system_test.sh; SYSTEM=$?

echo
echo "################ REGRESSION RESULT ############"
[ $UNIT -eq 0 ]   && echo "Unit tests:   PASSED" || echo "Unit tests:   FAILED"
[ $SYSTEM -eq 0 ] && echo "System tests: PASSED" || echo "System tests: FAILED"
if [ $UNIT -eq 0 ] && [ $SYSTEM -eq 0 ]; then echo "NO REGRESSIONS - safe to commit"; exit 0
else echo "REGRESSION FOUND - fix before committing"; exit 1; fi
