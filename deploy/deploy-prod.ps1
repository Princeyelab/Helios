#!/usr/bin/env pwsh
# Script de déploiement automatique vers la production
# Usage: .\deploy-prod.ps1

Write-Host "🚀 Déploiement automatique vers PRODUCTION" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan

# Configuration
$WINSCP_PATH = "C:\Program Files (x86)\WinSCP\WinSCP.com"
$SSH_HOST = "ssh.cluster031.hosting.ovh.net"
$SSH_USER = "flyitta"
$SSH_PASS = "HelloSwiss2025"
$REMOTE_BASE = "/home/flyitta/www/internal/tools/helios"

# Vérifier que WinSCP existe
if (-not (Test-Path $WINSCP_PATH)) {
    Write-Host "❌ WinSCP non trouvé à: $WINSCP_PATH" -ForegroundColor Red
    exit 1
}

# Récupérer les fichiers modifiés (staged ou non)
Write-Host "`n📋 Récupération des fichiers modifiés..." -ForegroundColor Yellow
$modifiedFiles = git diff --name-only HEAD
$stagedFiles = git diff --cached --name-only

# Combiner et dédupliquer
$allFiles = ($modifiedFiles + $stagedFiles) | Where-Object { $_ } | Sort-Object -Unique

if ($allFiles.Count -eq 0) {
    Write-Host "✅ Aucun fichier modifié à déployer" -ForegroundColor Green
    exit 0
}

Write-Host "`n📦 Fichiers à déployer:" -ForegroundColor Cyan
$allFiles | ForEach-Object { Write-Host "   - $_" -ForegroundColor White }

# Créer le script WinSCP
$scriptContent = @"
option batch on
option confirm off
open sftp://$($SSH_USER):$($SSH_PASS)@$($SSH_HOST) -hostkey=*
"@

# Ajouter les commandes put pour chaque fichier
foreach ($file in $allFiles) {
    # Convertir les chemins Windows vers Unix
    $localPath = $file -replace '/', '\'
    $remotePath = "$REMOTE_BASE/$($file -replace '\\', '/')"

    # Vérifier que le fichier existe localement
    if (Test-Path $localPath) {
        $scriptContent += "`nput `"$localPath`" `"$remotePath`""
    }
}

$scriptContent += "`nexit"

# Sauvegarder le script
$scriptFile = "winscp-deploy-temp.txt"
$scriptContent | Out-File -FilePath $scriptFile -Encoding ASCII

Write-Host "`n🔄 Déploiement en cours..." -ForegroundColor Yellow

# Exécuter WinSCP
$output = & $WINSCP_PATH /script=$scriptFile 2>&1

# Afficher le résultat
if ($LASTEXITCODE -eq 0) {
    Write-Host "`n✅ Déploiement réussi!" -ForegroundColor Green
    $output | Select-String -Pattern "100%" | ForEach-Object {
        Write-Host "   $_" -ForegroundColor Green
    }
} else {
    Write-Host "`n❌ Erreur lors du déploiement" -ForegroundColor Red
    Write-Host $output -ForegroundColor Red
}

# Nettoyer
Remove-Item $scriptFile -ErrorAction SilentlyContinue

Write-Host "`n==========================================" -ForegroundColor Cyan
Write-Host "✨ Terminé!" -ForegroundColor Cyan
