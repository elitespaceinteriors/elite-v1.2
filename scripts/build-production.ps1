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
    if ($version -ne 'v1.3.25') { throw "Expected VERSION.txt to be v1.3.25; found $version" }
    if (Test-Path -LiteralPath $archivePath) { throw "Refusing to overwrite an existing release archive: $archivePath" }
    if (-not (Test-Path -LiteralPath $vendorArchivePath -PathType Leaf)) { throw "Production dependency source archive is missing: $vendorArchivePath" }
    if (-not (Test-Path -LiteralPath (Join-Path $root 'public/build/manifest.json') -PathType Leaf)) { throw 'Vite assets are missing; run npm run build first.' }

    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $localLockHash = (Get-FileHash -LiteralPath $lockPath -Algorithm SHA256).Hash
    $sourceArchive = [IO.Compression.ZipFile]::OpenRead($vendorArchivePath)
    try {
        $archiveLock = $sourceArchive.GetEntry('composer.lock')
        if (-not $archiveLock) { throw 'The production dependency source archive has no composer.lock.' }
        $lockStream = $archiveLock.Open()
        try {
            $sha = [Security.Cryptography.SHA256]::Create()
            try { $archiveLockHash = [Convert]::ToHexString($sha.ComputeHash($lockStream)) } finally { $sha.Dispose() }
        } finally {
            $lockStream.Dispose()
        }
        if ($localLockHash -ne $archiveLockHash) { throw 'The production dependency archive lock does not match this source checkout.' }

        [void] [IO.Directory]::CreateDirectory($stage)
        $stageCreated = $true
        $skipRootDirectories = @('.git', 'node_modules', 'vendor', 'tests', 'storage', 'build', 'scripts')
        $skipFiles = @('.env', '.env.testing', '.tmp-php83.ini', '.phpunit.result.cache', 'phpunit.xml', 'AGENTS.md', 'export-data.xlsx', 'export-data.sql', 'installed.lock')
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
    # Ensure new application classes are present in both generated optimized class maps.
    $classMapPath = Join-Path $stage 'vendor/composer/autoload_classmap.php'
    $staticMapPath = Join-Path $stage 'vendor/composer/autoload_static.php'
    $classMapText = [IO.File]::ReadAllText($classMapPath)
    $staticMapText = [IO.File]::ReadAllText($staticMapPath)
    $classMapAnchor = "    'App\\Livewire\\QuotationEditor' => `$baseDir . '/app/Livewire/QuotationEditor.php',"
    $classMapLine = "    'App\\Livewire\\QuotationLineInlineEditor' => `$baseDir . '/app/Livewire/QuotationLineInlineEditor.php',"
    $classMapModelAnchor = "    'App\\Models\\QuotationFamily' => `$baseDir . '/app/Models/QuotationFamily.php',"
    $classMapModelLine = "    'App\\Models\\QuotationFamilyMember' => `$baseDir . '/app/Models/QuotationFamilyMember.php',"
    $classMapSupportAnchor = "    'App\\Models\\QuotationFamily' => `$baseDir . '/app/Models/QuotationFamily.php',"
    $classMapSupportLine = "    'App\\Support\\TablePagination' => `$baseDir . '/app/Support/TablePagination.php',"
    $classMapProfileAnchor = "    'App\\Livewire\\UserManager' => `$baseDir . '/app/Livewire/UserManager.php',"
    $classMapProfileLine = "    'App\\Livewire\\UserProfile' => `$baseDir . '/app/Livewire/UserProfile.php',"
    $classMapExportAnchor = "    'App\\Services\\QuotationNumberingService' => `$baseDir . '/app/Services/QuotationNumberingService.php',"
    $classMapPhotoAnchor = "    'App\\Http\\Controllers\\QuotationController' => `$baseDir . '/app/Http/Controllers/QuotationController.php',"
    $classMapPhotoLine = "    'App\\Http\\Controllers\\ProfilePhotoController' => `$baseDir . '/app/Http/Controllers/ProfilePhotoController.php',"
    $classMapUtf8Anchor = $classMapSupportLine
    $classMapUtf8Line = "    'App\\Support\\Utf8Sanitizer' => `$baseDir . '/app/Support/Utf8Sanitizer.php',"
    $classMapDraftPdfLine = "    'App\\Services\\QuotationDraftPdfService' => `$baseDir . '/app/Services/QuotationDraftPdfService.php',"
    $classMapExportLine = "    'App\\Services\\QuotationExportPresenter' => `$baseDir . '/app/Services/QuotationExportPresenter.php',"
    $classMapUtilityManagerLine = "    'App\\Livewire\\UtilityToolManager' => `$baseDir . '/app/Livewire/UtilityToolManager.php',"
    $staticMapUtilityManagerLine = "        'App\\Livewire\\UtilityToolManager' => __DIR__ . '/../..' . '/app/Livewire/UtilityToolManager.php',"
    $classMapUtilityLauncherLine = "    'App\\Livewire\\UtilityToolLauncher' => `$baseDir . '/app/Livewire/UtilityToolLauncher.php',"
    $staticMapUtilityLauncherLine = "        'App\\Livewire\\UtilityToolLauncher' => __DIR__ . '/../..' . '/app/Livewire/UtilityToolLauncher.php',"
    $classMapUtilityCatalogLine = "    'App\\Services\\UtilityToolCatalog' => `$baseDir . '/app/Services/UtilityToolCatalog.php',"
    $staticMapUtilityCatalogLine = "        'App\\Services\\UtilityToolCatalog' => __DIR__ . '/../..' . '/app/Services/UtilityToolCatalog.php',"
    $staticMapAnchor = "        'App\\Livewire\\QuotationEditor' => __DIR__ . '/../..' . '/app/Livewire/QuotationEditor.php',"
    $staticMapLine = "        'App\\Livewire\\QuotationLineInlineEditor' => __DIR__ . '/../..' . '/app/Livewire/QuotationLineInlineEditor.php',"
    $staticMapModelAnchor = "        'App\\Models\\QuotationFamily' => __DIR__ . '/../..' . '/app/Models/QuotationFamily.php',"
    $staticMapModelLine = "        'App\\Models\\QuotationFamilyMember' => __DIR__ . '/../..' . '/app/Models/QuotationFamilyMember.php',"
    $staticMapSupportAnchor = "        'App\\Models\\QuotationFamily' => __DIR__ . '/../..' . '/app/Models/QuotationFamily.php',"
    $staticMapSupportLine = "        'App\\Support\\TablePagination' => __DIR__ . '/../..' . '/app/Support/TablePagination.php',"
    $staticMapProfileAnchor = "        'App\\Livewire\\UserManager' => __DIR__ . '/../..' . '/app/Livewire/UserManager.php',"
    $staticMapProfileLine = "        'App\\Livewire\\UserProfile' => __DIR__ . '/../..' . '/app/Livewire/UserProfile.php',"
    $staticMapExportAnchor = "        'App\\Services\\QuotationNumberingService' => __DIR__ . '/../..' . '/app/Services/QuotationNumberingService.php',"
    $staticMapPhotoAnchor = "        'App\\Http\\Controllers\\QuotationController' => __DIR__ . '/../..' . '/app/Http/Controllers/QuotationController.php',"
    $staticMapPhotoLine = "        'App\\Http\\Controllers\\ProfilePhotoController' => __DIR__ . '/../..' . '/app/Http/Controllers/ProfilePhotoController.php',"
    $staticMapUtf8Anchor = $staticMapSupportLine
    $staticMapUtf8Line = "        'App\\Support\\Utf8Sanitizer' => __DIR__ . '/../..' . '/app/Support/Utf8Sanitizer.php',"
    $staticMapDraftPdfLine = "        'App\\Services\\QuotationDraftPdfService' => __DIR__ . '/../..' . '/app/Services/QuotationDraftPdfService.php',"
    $staticMapExportLine = "        'App\\Services\\QuotationExportPresenter' => __DIR__ . '/../..' . '/app/Services/QuotationExportPresenter.php',"

    if (-not $classMapText.Contains("'App\\Livewire\\QuotationLineInlineEditor'")) {
        if (-not $classMapText.Contains($classMapAnchor)) { throw 'Cannot locate the production Composer class-map insertion point.' }
        $classMapText = $classMapText.Replace($classMapAnchor, $classMapAnchor + "`n" + $classMapLine)
        [IO.File]::WriteAllText($classMapPath, $classMapText, [Text.UTF8Encoding]::new($false))
    }
    if (-not $staticMapText.Contains("'App\\Livewire\\QuotationLineInlineEditor'")) {
        if (-not $staticMapText.Contains($staticMapAnchor)) { throw 'Cannot locate the production Composer static class-map insertion point.' }
        $staticMapText = $staticMapText.Replace($staticMapAnchor, $staticMapAnchor + "`n" + $staticMapLine)
        [IO.File]::WriteAllText($staticMapPath, $staticMapText, [Text.UTF8Encoding]::new($false))
    }
    if (-not $classMapText.Contains("'App\\Models\\QuotationFamilyMember'")) {
        if (-not $classMapText.Contains($classMapModelAnchor)) { throw 'Cannot locate the production model class-map insertion point.' }
        $classMapText = $classMapText.Replace($classMapModelAnchor, $classMapModelAnchor + "`n" + $classMapModelLine)
        [IO.File]::WriteAllText($classMapPath, $classMapText, [Text.UTF8Encoding]::new($false))
    }
    if (-not $staticMapText.Contains("'App\\Models\\QuotationFamilyMember'")) {
        if (-not $staticMapText.Contains($staticMapModelAnchor)) { throw 'Cannot locate the production static model class-map insertion point.' }
        $staticMapText = $staticMapText.Replace($staticMapModelAnchor, $staticMapModelAnchor + "`n" + $staticMapModelLine)
        [IO.File]::WriteAllText($staticMapPath, $staticMapText, [Text.UTF8Encoding]::new($false))
    }
    if (-not $classMapText.Contains("'App\\Support\\TablePagination'")) {
        if (-not $classMapText.Contains($classMapSupportAnchor)) { throw 'Cannot locate the production support class-map insertion point.' }
        $classMapText = $classMapText.Replace($classMapSupportAnchor, $classMapSupportAnchor + "`n" + $classMapSupportLine)
        [IO.File]::WriteAllText($classMapPath, $classMapText, [Text.UTF8Encoding]::new($false))
    }
    if (-not $staticMapText.Contains("'App\\Support\\TablePagination'")) {
        if (-not $staticMapText.Contains($staticMapSupportAnchor)) { throw 'Cannot locate the production support static class-map insertion point.' }
        $staticMapText = $staticMapText.Replace($staticMapSupportAnchor, $staticMapSupportAnchor + "`n" + $staticMapSupportLine)
        [IO.File]::WriteAllText($staticMapPath, $staticMapText, [Text.UTF8Encoding]::new($false))
    }
    if (-not $classMapText.Contains("'App\\Livewire\\UserProfile'")) {
        if (-not $classMapText.Contains($classMapProfileAnchor)) { throw 'Cannot locate the production user-profile class-map insertion point.' }
        $classMapText = $classMapText.Replace($classMapProfileAnchor, $classMapProfileAnchor + "`n" + $classMapProfileLine)
        [IO.File]::WriteAllText($classMapPath, $classMapText, [Text.UTF8Encoding]::new($false))
    }
    if (-not $staticMapText.Contains("'App\\Livewire\\UserProfile'")) {
        if (-not $staticMapText.Contains($staticMapProfileAnchor)) { throw 'Cannot locate the production user-profile static class-map insertion point.' }
        $staticMapText = $staticMapText.Replace($staticMapProfileAnchor, $staticMapProfileAnchor + "`n" + $staticMapProfileLine)
        [IO.File]::WriteAllText($staticMapPath, $staticMapText, [Text.UTF8Encoding]::new($false))
    }
    foreach ($appClass in @(
        @{ Name = 'App\Services\QuotationDraftPdfService'; Line = $classMapDraftPdfLine; Anchor = $classMapExportAnchor; StaticLine = $staticMapDraftPdfLine; StaticAnchor = $staticMapExportAnchor },
        @{ Name = 'App\Services\QuotationExportPresenter'; Line = $classMapExportLine; Anchor = $classMapExportAnchor; StaticLine = $staticMapExportLine; StaticAnchor = $staticMapExportAnchor },
        @{ Name = 'App\Services\QuotationSpreadsheetExporter'; Line = "    'App\\Services\\QuotationSpreadsheetExporter' => `$baseDir . '/app/Services/QuotationSpreadsheetExporter.php',"; Anchor = $classMapExportAnchor; StaticLine = "        'App\\Services\\QuotationSpreadsheetExporter' => __DIR__ . '/../..' . '/app/Services/QuotationSpreadsheetExporter.php',"; StaticAnchor = $staticMapExportAnchor },
        @{ Name = 'App\Support\Utf8Sanitizer'; Line = $classMapUtf8Line; Anchor = $classMapUtf8Anchor; StaticLine = $staticMapUtf8Line; StaticAnchor = $staticMapUtf8Anchor },
        @{ Name = 'App\Http\Controllers\ProfilePhotoController'; Line = $classMapPhotoLine; Anchor = $classMapPhotoAnchor; StaticLine = $staticMapPhotoLine; StaticAnchor = $staticMapPhotoAnchor },
        @{ Name = 'App\Livewire\UtilityToolManager'; Line = $classMapUtilityManagerLine; Anchor = $classMapProfileAnchor; StaticLine = $staticMapUtilityManagerLine; StaticAnchor = $staticMapProfileAnchor },
        @{ Name = 'App\Livewire\UtilityToolLauncher'; Line = $classMapUtilityLauncherLine; Anchor = $classMapProfileAnchor; StaticLine = $staticMapUtilityLauncherLine; StaticAnchor = $staticMapProfileAnchor },
        @{ Name = 'App\Services\UtilityToolCatalog'; Line = $classMapUtilityCatalogLine; Anchor = $classMapExportAnchor; StaticLine = $staticMapUtilityCatalogLine; StaticAnchor = $staticMapExportAnchor }
    )) {
        if (-not $classMapText.Contains("'$($appClass.Name)'")) {
            if (-not $classMapText.Contains($appClass.Anchor)) { throw "Cannot locate the production class-map insertion point for $($appClass.Name)." }
            $classMapText = $classMapText.Replace($appClass.Anchor, $appClass.Anchor + "`n" + $appClass.Line)
            [IO.File]::WriteAllText($classMapPath, $classMapText, [Text.UTF8Encoding]::new($false))
        }
        if (-not $staticMapText.Contains("'$($appClass.Name)'")) {
            if (-not $staticMapText.Contains($appClass.StaticAnchor)) { throw "Cannot locate the production static class-map insertion point for $($appClass.Name)." }
            $staticMapText = $staticMapText.Replace($appClass.StaticAnchor, $appClass.StaticAnchor + "`n" + $appClass.StaticLine)
            [IO.File]::WriteAllText($staticMapPath, $staticMapText, [Text.UTF8Encoding]::new($false))
        }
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
The optimized Composer class map includes all application classes introduced after the dependency snapshot, including App\Livewire\QuotationLineInlineEditor, App\Livewire\UserProfile, App\Livewire\UtilityToolManager, App\Livewire\UtilityToolLauncher, App\Models\QuotationFamilyMember, App\Support\TablePagination, App\Support\Utf8Sanitizer, App\Services\QuotationDraftPdfService, App\Services\QuotationExportPresenter, App\Services\QuotationSpreadsheetExporter, App\Services\UtilityToolCatalog, and App\Http\Controllers\ProfilePhotoController.
PHP upload limits: public/.user.ini sets upload_max_filesize to 16M and post_max_size to 32M.
Deployment: not performed.
Excluded: local environment files, installation locks, database files and exports, runtime storage data, tests, Git metadata, node_modules, and Composer development packages.
"@
    [IO.File]::WriteAllText((Join-Path $stage 'BUILD_MANIFEST.txt'), $manifest, [Text.UTF8Encoding]::new($false))

    [IO.Compression.ZipFile]::CreateFromDirectory($stage, $archivePath, [IO.Compression.CompressionLevel]::Optimal, $false)
    $archiveCreated = $true

    $package = [IO.Compression.ZipFile]::OpenRead($archivePath)
    try {
        $names = [Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
        foreach ($entry in $package.Entries) { [void] $names.Add($entry.FullName) }
        $entryCount = $package.Entries.Count
        foreach ($required in @('artisan', 'VERSION.txt', '.env.example', '.htaccess', 'INSTALLATION.txt', 'bootstrap/prepare-installer-environment.php', 'bootstrap/prepare-release-upgrade.php', 'database/migrations/2026_12_07_000001_add_quotation_category_descriptions_and_permissions.php', 'database/migrations/2026_12_08_000001_add_family_to_quotation_drafts.php', 'database/migrations/2026_12_08_000001_add_quotation_family_member_access.php', 'database/migrations/2026_12_11_000001_allow_multiple_correction_drafts_per_quotation_revision.php', 'database/migrations/2026_12_11_000002_add_phone_and_profile_photo_to_users.php', 'database/migrations/2026_12_18_000001_add_line_reconciliation_to_purchase_orders.php', 'database/migrations/2026_12_18_000002_ensure_purchase_order_permissions_registered.php', 'app/Livewire/QuotationLineInlineEditor.php', 'app/Livewire/UserProfile.php', 'app/Livewire/UtilityToolManager.php', 'app/Livewire/UtilityToolLauncher.php', 'app/Models/QuotationFamilyMember.php', 'app/Services/UtilityToolCatalog.php', 'resources/views/livewire/utility-tool-manager.blade.php', 'resources/views/livewire/utility-tool-launcher.blade.php', 'config/utility-tools.php', 'vendor/autoload.php', 'vendor/composer/autoload_classmap.php', 'vendor/composer/autoload_static.php', 'public/index.php', 'public/.user.ini', 'public/build/manifest.json', 'public/images/elite-space-interiors-logo.jpeg', 'BUILD_MANIFEST.txt')) {
            if (-not $names.Contains($required)) { throw "Required release file is missing: $required" }
        }
        foreach ($name in $names) {
            if ($name -eq '.env' -or $name -eq '.env.testing' -or $name -eq 'AGENTS.md' -or $name -eq '.tmp-php83.ini' -or $name -eq 'phpunit.xml' -or $name -match '(^|/)(\.git|node_modules|tests)/' -or $name -match '(^|/)installed\.lock$' -or $name -match '(^|/)export-data\.(xlsx|sql)$' -or $name -match '\.(sqlite|sqlite3|db|log)$' -or ($name -match '^storage/' -and -not $name.EndsWith('/') -and $name -notmatch '^storage/.+\.gitignore$')) {
                throw "A forbidden or runtime file is present in the release archive: $name"
            }
        }
        $archiveVersion = $package.GetEntry('VERSION.txt')
        $reader = [IO.StreamReader]::new($archiveVersion.Open())
        try { if ($reader.ReadToEnd().Trim() -ne $version) { throw 'Archive version does not match the requested release.' } } finally { $reader.Dispose() }
        $installedEntry = $package.GetEntry('vendor/composer/installed.json')
        if (-not $installedEntry) { throw 'Production Composer package metadata is missing.' }
        $reader = [IO.StreamReader]::new($installedEntry.Open())
        try { $installed = $reader.ReadToEnd() | ConvertFrom-Json -AsHashtable } finally { $reader.Dispose() }
        if ($installed['dev'] -ne $false) { throw 'Composer metadata is not marked as a production install.' }
        if ($entryCount -lt 1000) { throw 'The archive entry count is too low for the expected complete application package.' }
    } finally {
        $package.Dispose()
    }

    $php = 'C:\wamp64\bin\php\php8.3.37\php.exe'
    $autoloadCheck = "require 'vendor/autoload.php'; `$classes = ['App\\Livewire\\QuotationLineInlineEditor', 'App\\Livewire\\UserProfile', 'App\\Livewire\\UtilityToolManager', 'App\\Livewire\\UtilityToolLauncher', 'App\\Models\\QuotationFamilyMember', 'App\\Support\\TablePagination', 'App\\Support\\Utf8Sanitizer', 'App\\Services\\QuotationDraftPdfService', 'App\\Services\\QuotationExportPresenter', 'App\\Services\\QuotationSpreadsheetExporter', 'App\\Services\\UtilityToolCatalog', 'App\\Http\\Controllers\\QuotationController', 'App\\Http\\Controllers\\ProfilePhotoController']; `$missing = array_values(array_filter(`$classes, fn (`$class) => !class_exists(`$class))); if (`$missing) { fwrite(STDERR, 'Composer could not load: '.implode(', ', `$missing)); exit(1); } echo 'PRODUCTION_AUTOLOAD_VERIFIED';"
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
