<#
  Supply-chain audit for the whole project (Phase 17, Task 6).
  Run from the project root (the folder that contains "backend" and "frontend"):
      powershell -ExecutionPolicy Bypass -File .\scripts\security-audit.ps1
  It changes nothing. It writes everything to security-audit-report.txt, which you can send to me.
#>
$ErrorActionPreference = 'Continue'
$root = (Get-Location).Path
$report = Join-Path $root 'security-audit-report.txt'
"Security audit $(Get-Date -Format s)" | Out-File $report

function Section($title, [scriptblock]$body) {
    "`n===== $title =====" | Tee-Object -FilePath $report -Append
    & $body 2>&1 | Tee-Object -FilePath $report -Append
}

Push-Location (Join-Path $root 'backend')
Section 'PHP: composer validate'            { composer validate --no-check-publish }
Section 'PHP: composer audit (known vulnerabilities)' { composer audit }
Section 'PHP: composer outdated (direct)'   { composer outdated --direct }
Pop-Location

Push-Location (Join-Path $root 'frontend')
Section 'JS: npm audit (production packages)' { npm audit --omit=dev }
Section 'JS: npm audit (all packages)'        { npm audit }
Section 'JS: npm audit signatures (registry signatures)' { npm audit signatures }
Section 'JS: direct dependencies'             { npm ls --depth=0 }
Section 'JS: outdated'                        { npm outdated }
Pop-Location

"`nDone. Report saved to $report" | Tee-Object -FilePath $report -Append
