<#
  Phase 17 retest: runs EVERY security test, the whole suite, the security report and the audits,
  and writes one file you can send to me and keep as evidence.
  Run from the project root (the folder with "backend" and "frontend"):
      powershell -ExecutionPolicy Bypass -File .\scripts\phase17-retest.ps1
  It changes no code and no data (the tests roll back their database changes).
#>
$ErrorActionPreference = 'Continue'
$root = (Get-Location).Path
$out  = Join-Path $root 'phase17-retest-report.txt'
"Phase 17 retest  $(Get-Date -Format s)" | Out-File $out

function Run($title, $dir, [scriptblock]$cmd) {
    "`n===== $title =====" | Tee-Object -FilePath $out -Append
    Push-Location (Join-Path $root $dir)
    & $cmd 2>&1 | Tee-Object -FilePath $out -Append
    Pop-Location
}

Run 'Security tests only'  'backend' { php artisan test --filter=Security }
Run 'Whole test suite'     'backend' { php artisan test }
Run 'Security report (24 h)' 'backend' { php artisan security:report }
Run 'composer audit'       'backend' { composer audit }
Run 'npm audit (production)' 'frontend' { npm audit --omit=dev }
Run 'Frontend lint'        'frontend' { npm run lint }
Run 'Frontend build'       'frontend' { npm run build }

"`nDone. Send me the file: $out" | Tee-Object -FilePath $out -Append
