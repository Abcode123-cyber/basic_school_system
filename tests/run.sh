#!/bin/sh
# Compact phpunit summary.
cd "$(dirname "$0")/.." && php artisan test "$@" 2>&1 | python3 -c "
import sys,json
t=sys.stdin.read()
try:
  d=json.loads(t.strip().splitlines()[-1])
  print(d['result'].upper(),'tests=%s passed=%s assertions=%s'%(d['tests'],d['passed'],d.get('assertions')))
  for f in d.get('failures',[]): print('FAIL',f['test'].split('::')[-1],'line',f['line'],'-',f['message'][:600])
  for f in d.get('error_details',[]): print('ERR ',f['test'].split('::')[-1],'line',f['line'],'-',f['message'][:600])
except Exception: print(t[-3500:])
"
