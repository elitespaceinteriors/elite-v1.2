$ErrorActionPreference = 'Stop'

$domain = 'local.elitespaceinteriors.com'
$hostsFile = 'C:\Windows\System32\drivers\etc\hosts'
$caCertificate = 'C:\Users\ADMIN\AppData\Local\EliteSpaceInteriors\local-ca\elite-local-ca.crt'
$backupFile = "$hostsFile.codex-backup-20261205"
$resultFile = Join-Path $PSScriptRoot 'local-domain-setup-result.txt'

if (-not (Test-Path -LiteralPath $caCertificate)) {
    throw 'The local development CA certificate is missing.'
}

$hostsContent = [IO.File]::ReadAllText($hostsFile)
if ($hostsContent -notmatch '(?im)^\s*127\.0\.0\.1\s+local\.elitespaceinteriors\.com(?:\s|$)') {
    if (-not (Test-Path -LiteralPath $backupFile)) {
        Copy-Item -LiteralPath $hostsFile -Destination $backupFile
    }

    [IO.File]::WriteAllText(
        $hostsFile,
        $hostsContent.TrimEnd() + "`r`n127.0.0.1 local.elitespaceinteriors.com`r`n",
        [Text.Encoding]::ASCII
    )
}

$certificate = [Security.Cryptography.X509Certificates.X509Certificate2]::new($caCertificate)
$store = [Security.Cryptography.X509Certificates.X509Store]::new('Root', 'CurrentUser')
$store.Open([Security.Cryptography.X509Certificates.OpenFlags]::ReadWrite)
try {
    $existing = $store.Certificates.Find(
        [Security.Cryptography.X509Certificates.X509FindType]::FindByThumbprint,
        $certificate.Thumbprint,
        $false
    )

    if ($existing.Count -eq 0) {
        $store.Add($certificate)
    }
}
finally {
    $store.Close()
}

$result = [ordered]@{
    domain = $domain
    hostEntry = $true
    trustedRootThumbprint = $certificate.Thumbprint
    currentWindowsUser = [Security.Principal.WindowsIdentity]::GetCurrent().Name
}
[IO.File]::WriteAllText($resultFile, ($result | ConvertTo-Json -Compress), [Text.UTF8Encoding]::new($false))
