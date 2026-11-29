$projectRoot = Resolve-Path (Join-Path $PSScriptRoot '..\..')
$backupFile = Join-Path $PSScriptRoot 'app.css'
$themeFile = Join-Path $projectRoot 'resources\css\app.css'
$componentsBackup = Join-Path $PSScriptRoot 'components.json'
$componentsFile = Join-Path $projectRoot 'components.json'

Copy-Item -LiteralPath $backupFile -Destination $themeFile -Force -ErrorAction Stop
Copy-Item -LiteralPath $componentsBackup -Destination $componentsFile -Force -ErrorAction Stop
Write-Output 'Restored the original global theme and shadcn configuration. Run npm run build to rebuild the frontend.'
