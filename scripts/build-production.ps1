param(
    [string] $VendorSourceArchive = 'build/elite-v1.3.2.zip'
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$buildDirectory = Join-Path $root 'build'
$version = (Get-Content (Join-Path $root 'VERSION.txt') -Raw).Trim()
$archivePath = Join-Path $buildDirectory "elite-$version.zip"
$vendorArchivePath = Join-Path $root $VendorSourceArchive
$lockPath = Join-Path $root 'composer.lock'
$stage = Join-Path $buildDirectory ('.staging-' + $version + '-' + [guid]::NewGuid().ToString('N'))
$stageCreated = $false
$archiveCreated = $false
$buildVerified = $false

function Copy-ZipEntry {
    param([System.IO.Compression.ZipArchiveEntry] $Entry, [string] $DestinationRoot)

    $relativePath = $Entry.FullName.Replace('/', [IO.Path]::DirectorySeparatorChar)
    $destination = [IO.Path]::GetFullPath((Join-Path $DestinationRoot $relativePath))
    $rootPrefix = [IO.Path]::GetFullPath($DestinationRoot).TrimEnd([IO.Path]::DirectorySeparatorChar) + [IO.Path]::DirectorySeparatorChar
    if (-not $destination.StartsWith($rootPrefix, [StringComparison]::OrdinalIgnoreCase)) {
        throw "Archive entry escapes the staging directory: $($Entry.FullName)"
    }

    if ($Entry.FullName.EndsWith('/')) {
        [void] [IO.Directory]::CreateDirectory($destination)
        return
    }

    [void] [IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($destination))
    $inputStream = $Entry.Open()
    try {
        $outputStream = [IO.File]::Create($destination)
        try { $inputStream.CopyTo($outputStream) } finally { $outputStream.Dispose() }
    } finally {
        $inputStream.Dispose()
    }
}

try {
    if ($version -notmatch '^v\d+\.\d+\.\d+$') { throw "VERSION.txt is not a release version: $version" }
    if (Test-Path -LiteralPath $archivePath) { throw "Refusing to overwrite an existing release archive: $archivePath" }
    if (-not (Test-Path -LiteralPath $vendorArchivePath -PathType Leaf)) { throw "Production dependency source archive is missing: $vendorArchivePath" }
    if (-not (Test-Path -LiteralPath (Join-Path $root 'public/build/manifest.json') -PathType Leaf)) { throw 'Vite assets are missing; run npm run build first.' }

    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $localLockHash = (Get-FileHash -LiteralPath $lockPath -Algorithm SHA256).Hash
    $sourceArchive = [IO.Compression.ZipFile]::OpenRead($vendorArchivePath)
    try {
        $archiveLock = $sourceArchive.GetEntry('composer.lock')
        if (-not $archiveLock) { throw 'The production dependency source archive has no composer.lock.' }
        $lockStream = $archiveLock.Open()
        try {
            $sha = [Security.Cryptography.SHA256]::Create()
            try { $archiveLockHash = [BitConverter]::ToString($sha.ComputeHash($lockStream)).Replace('-', '') } finally { $sha.Dispose() }
        } finally {
            $lockStream.Dispose()
        }
        if ($localLockHash -ne $archiveLockHash) { throw 'The production dependency archive lock does not match this source checkout.' }

        [void] [IO.Directory]::CreateDirectory($stage)
        $stageCreated = $true
        $skipRootDirectories = @('.git', '.claude', 'node_modules', 'vendor', 'tests', 'storage', 'build', 'scripts', 'mobile', 'tmp')
        $skipFiles = @('.git', '.env', '.env.testing', '.tmp-php83.ini', '.phpunit.result.cache', 'phpunit.xml', 'AGENTS.md', 'export-data.xlsx', 'export-data.sql', 'installed.lock')
        $pendingDirectories = [Collections.Generic.Stack[string]]::new()
        $pendingDirectories.Push($root)

        while ($pendingDirectories.Count -gt 0) {
            $currentDirectory = $pendingDirectories.Pop()
            foreach ($entry in Get-ChildItem -LiteralPath $currentDirectory -Force) {
                $relative = $entry.FullName.Substring($root.Length + 1).Replace('\', '/')
                if (($entry.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { continue }

                if ($entry.PSIsContainer) {
                    if ($relative.IndexOf('/') -lt 0 -and $skipRootDirectories -contains $entry.Name) { continue }
                    $pendingDirectories.Push($entry.FullName)
                    continue
                }

                if ($skipFiles -contains $entry.Name) { continue }
                if ($entry.Name -match '\.(sqlite|sqlite3|db|log)$') { continue }
                if ($relative -match '^bootstrap/cache/.+\.php$') { continue }

                $destination = Join-Path $stage $relative.Replace('/', [IO.Path]::DirectorySeparatorChar)
                [void] [IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($destination))
                [IO.File]::Copy($entry.FullName, $destination, $true)
            }
        }

        foreach ($entry in $sourceArchive.Entries) {
            if ($entry.FullName.StartsWith('vendor/', [StringComparison]::Ordinal) -and $entry.FullName -notmatch '(^|/)(\.git|tests?)(/|$)') {
                Copy-ZipEntry -Entry $entry -DestinationRoot $stage
            }
        }
    } finally {
        $sourceArchive.Dispose()
    }

    # The locked production dependencies are reused only when composer.lock matches.
    # Rebuild the App\ entries in both optimized class maps from the source being packaged.
    $stageApp = Join-Path $stage 'app'
    $appClasses = @(Get-ChildItem -LiteralPath $stageApp -Recurse -File -Filter '*.php' | ForEach-Object {
        $_.FullName.Substring($stageApp.Length + 1).Replace('\', '/')
    } | Sort-Object)
    if ($appClasses.Count -lt 1) { throw 'No application classes were staged.' }
    foreach ($map in @(
        @{ File = 'vendor/composer/autoload_classmap.php'; Anchor = "return array(`n"; Indent = '    '; Base = '$baseDir . ''/app/' },
        @{ File = 'vendor/composer/autoload_static.php'; Anchor = "public static `$classMap = array (`n"; Indent = '        '; Base = '__DIR__ . ''/../..'' . ''/app/' }
    )) {
        $mapPath = Join-Path $stage $map.File
        $mapText = [IO.File]::ReadAllText($mapPath).Replace("`r`n", "`n")
        $mapText = [regex]::Replace($mapText, "(?m)^\s+'App\\\\[^\n]*=>[^\n]*/app/[^\n]*\n", '')
        if (-not $mapText.Contains($map.Anchor)) { throw "Cannot locate the class-map insertion point in $($map.File)." }
        $lines = foreach ($file in $appClasses) {
            $class = 'App\\' + $file.Substring(0, $file.Length - 4).Replace('/', '\\')
            "$($map.Indent)'$class' => $($map.Base)$file',"
        }
        $mapText = $mapText.Replace($map.Anchor, $map.Anchor + ($lines -join "`n") + "`n")
        [IO.File]::WriteAllText($mapPath, $mapText, [Text.UTF8Encoding]::new($false))
    }

    foreach ($directory in @('storage/app/private/installation', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache')) {
        [void] [IO.Directory]::CreateDirectory((Join-Path $stage $directory))
    }
    foreach ($relative in @('storage/app/.gitignore', 'storage/app/private/.gitignore', 'storage/app/public/.gitignore', 'storage/framework/.gitignore', 'storage/framework/cache/.gitignore', 'storage/framework/sessions/.gitignore', 'storage/framework/views/.gitignore', 'storage/logs/.gitignore', 'bootstrap/cache/.gitignore')) {
        $placeholder = Join-Path $root $relative
        if (Test-Path -LiteralPath $placeholder -PathType Leaf) {
            $target = Join-Path $stage $relative
            [void] [IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($target))
            [IO.File]::Copy($placeholder, $target, $true)
        }
    }

    $manifest = @"
Elite MBOQ production package $version
Created locally: $((Get-Date).ToString('yyyy-MM-dd'))
Includes current Laravel source, installer files, production Vite assets, and Composer dependencies.
Composer lock SHA-256: $localLockHash
Production dependency source: $([IO.Path]::GetFileName($vendorArchivePath)); its composer.lock SHA-256 was verified identical.
The optimized Composer class map lists all $($appClasses.Count) application classes in this release.
PHP upload limits: public/.user.ini sets upload_max_filesize to 16M and post_max_size to 32M.
Deployment: not performed.
Excluded: local environment files, installation locks, database files and exports, runtime storage data, tests, Git metadata, node_modules, and Composer development packages.
"@
    [IO.File]::WriteAllText((Join-Path $stage 'BUILD_MANIFEST.txt'), $manifest, [Text.UTF8Encoding]::new($false))

    # Write entries one by one so paths always use '/', which Linux hosting requires.
    $archiveCreated = $true
    $output = [IO.Compression.ZipFile]::Open($archivePath, [IO.Compression.ZipArchiveMode]::Create)
    try {
        foreach ($item in Get-ChildItem -LiteralPath $stage -Recurse -Force) {
            $entryName = $item.FullName.Substring($stage.Length + 1).Replace('\', '/')
            if ($item.PSIsContainer) {
                if (-not (Get-ChildItem -LiteralPath $item.FullName -Force | Select-Object -First 1)) { [void] $output.CreateEntry($entryName + '/') }
                continue
            }
            [void] [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($output, $item.FullName, $entryName, [IO.Compression.CompressionLevel]::Optimal)
        }
    } finally {
        $output.Dispose()
    }

    $package = [IO.Compression.ZipFile]::OpenRead($archivePath)
    try {
        $names = [Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
        foreach ($entry in $package.Entries) { [void] $names.Add($entry.FullName) }
        $entryCount = $package.Entries.Count
        foreach ($required in @('artisan', 'VERSION.txt', '.env.example', '.htaccess', 'INSTALLATION.txt', 'bootstrap/prepare-installer-environment.php', 'bootstrap/prepare-release-upgrade.php', 'database/migrations/2026_12_07_000001_add_quotation_category_descriptions_and_permissions.php', 'database/migrations/2026_12_08_000001_add_family_to_quotation_drafts.php', 'database/migrations/2026_12_08_000001_add_quotation_family_member_access.php', 'database/migrations/2026_12_11_000001_allow_multiple_correction_drafts_per_quotation_revision.php', 'database/migrations/2026_12_11_000002_add_phone_and_profile_photo_to_users.php', 'database/migrations/2026_12_18_000001_add_line_reconciliation_to_purchase_orders.php', 'database/migrations/2026_12_18_000002_ensure_purchase_order_permissions_registered.php', 'app/Livewire/QuotationLineInlineEditor.php', 'app/Livewire/UserProfile.php', 'app/Livewire/UtilityToolManager.php', 'app/Livewire/UtilityToolLauncher.php', 'app/Models/QuotationFamilyMember.php', 'app/Services/UtilityToolCatalog.php', 'resources/views/livewire/utility-tool-manager.blade.php', 'resources/views/livewire/utility-tool-launcher.blade.php', 'config/utility-tools.php', 'vendor/autoload.php', 'vendor/composer/autoload_classmap.php', 'vendor/composer/autoload_static.php', 'public/index.php', 'public/.user.ini', 'public/build/manifest.json', 'public/images/elite-space-interiors-logo.jpeg', 'BUILD_MANIFEST.txt')) {
            if (-not $names.Contains($required)) { throw "Required release file is missing: $required" }
        }
        foreach ($folder in @('app', 'config', 'database/migrations', 'resources/views', 'routes')) {
            foreach ($file in Get-ChildItem -LiteralPath (Join-Path $root $folder) -Recurse -File -Filter '*.php') {
                $expected = $file.FullName.Substring($root.Length + 1).Replace('\', '/')
                if (-not $names.Contains($expected)) { throw "Source file is missing from the release: $expected" }
            }
        }
        foreach ($name in $names) {
            if ($name -eq '.env' -or $name -eq '.env.testing' -or $name -eq 'AGENTS.md' -or $name -eq '.tmp-php83.ini' -or $name -eq 'phpunit.xml' -or $name -match '(^|/)(\.git|node_modules|tests)/' -or $name -match '^tmp/' -or $name -match '\\' -or $name -match '(^|/)installed\.lock$' -or $name -match '(^|/)export-data\.(xlsx|sql)$' -or $name -match '\.(sqlite|sqlite3|db|log)$' -or ($name -match '^storage/' -and -not $name.EndsWith('/') -and $name -notmatch '^storage/.+\.gitignore$')) {
                throw "A forbidden or runtime file is present in the release archive: $name"
            }
        }
        $archiveVersion = $package.GetEntry('VERSION.txt')
        $reader = [IO.StreamReader]::new($archiveVersion.Open())
        try { if ($reader.ReadToEnd().Trim() -ne $version) { throw 'Archive version does not match the requested release.' } } finally { $reader.Dispose() }
        $installedEntry = $package.GetEntry('vendor/composer/installed.json')
        if (-not $installedEntry) { throw 'Production Composer package metadata is missing.' }
        $reader = [IO.StreamReader]::new($installedEntry.Open())
        try { $installedJson = $reader.ReadToEnd() } finally { $reader.Dispose() }
        if ($installedJson -notmatch '(?m)^    "dev": false,?\r?$') { throw 'Composer metadata is not marked as a production install.' }
        if ($entryCount -lt 1000) { throw 'The archive entry count is too low for the expected complete application package.' }
    } finally {
        $package.Dispose()
    }

    $php = 'C:\wamp64\bin\php\php8.3.37\php.exe'
    $autoloadCheck = "`$loader = require 'vendor/autoload.php'; `$missing = []; `$count = 0; foreach (array_keys(`$loader->getClassMap()) as `$class) { if (!str_starts_with(`$class, 'App\\')) continue; `$count++; if (!class_exists(`$class) && !interface_exists(`$class) && !trait_exists(`$class) && !enum_exists(`$class)) `$missing[] = `$class; } if (`$missing || `$count !== $($appClasses.Count)) { fwrite(STDERR, 'Composer could not load: '.implode(', ', `$missing).' ('.`$count.' mapped)'); exit(1); } echo 'PRODUCTION_AUTOLOAD_VERIFIED '.`$count.PHP_EOL;"
    Push-Location $stage
    try {
        & $php -c (Join-Path $root '.tmp-php83.ini') -r $autoloadCheck
        if ($LASTEXITCODE -ne 0) { throw 'Production Composer autoload check failed.' }
    } finally {
        Pop-Location
    }

    $fileInfo = Get-Item -LiteralPath $archivePath
    $archiveHash = (Get-FileHash -LiteralPath $archivePath -Algorithm SHA256).Hash
    Write-Output "PRODUCTION_BUILD_VERIFIED $version"
    Write-Output "ARCHIVE $archivePath"
    Write-Output "SIZE_BYTES $($fileInfo.Length)"
    Write-Output "ENTRY_COUNT $entryCount"
    Write-Output "SHA256 $archiveHash"
    $buildVerified = $true
} finally {
    if ($stageCreated -and (Test-Path -LiteralPath $stage)) {
        $resolvedStage = (Resolve-Path -LiteralPath $stage).Path
        $buildPrefix = [IO.Path]::GetFullPath($buildDirectory).TrimEnd([IO.Path]::DirectorySeparatorChar) + [IO.Path]::DirectorySeparatorChar
        if (-not $resolvedStage.StartsWith($buildPrefix, [StringComparison]::OrdinalIgnoreCase)) {
            throw "Refusing to remove a staging path outside build/: $resolvedStage"
        }
        Remove-Item -LiteralPath $resolvedStage -Recurse -Force
    }
    if ($archiveCreated -and -not $buildVerified -and (Test-Path -LiteralPath $archivePath)) {
        $resolvedArchive = (Resolve-Path -LiteralPath $archivePath).Path
        $buildPrefix = [IO.Path]::GetFullPath($buildDirectory).TrimEnd([IO.Path]::DirectorySeparatorChar) + [IO.Path]::DirectorySeparatorChar
        if (-not $resolvedArchive.StartsWith($buildPrefix, [StringComparison]::OrdinalIgnoreCase)) {
            throw "Refusing to remove a failed archive outside build/: $resolvedArchive"
        }
        Remove-Item -LiteralPath $resolvedArchive -Force
    }
}
