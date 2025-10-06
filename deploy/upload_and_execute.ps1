# Script PowerShell pour upload et exécution en prod
$ErrorActionPreference = "Stop"

$host_server = "ssh.cluster031.hosting.ovh.net"
$username = "flyitta"
$password = ConvertTo-SecureString "HelloSwiss2025" -AsPlainText -Force
$credential = New-Object System.Management.Automation.PSCredential ($username, $password)

$local_deploy = "C:\Users\tarik\Desktop\Helios\deploy\"
$remote_path = "/home/flyitta/www/internal/tools/helios/src/"

Write-Host "=== UPLOAD DES SCRIPTS VERS LA PRODUCTION ===" -ForegroundColor Cyan
Write-Host "Host: $host_server"
Write-Host "User: $username"
Write-Host ""

# Fonction pour exécuter une commande SSH
function Invoke-SSHCommand {
    param(
        [string]$Command
    )

    $plink = "plink.exe"
    if (Get-Command $plink -ErrorAction SilentlyContinue) {
        echo "HelloSwiss2025" | & $plink -ssh -pw "HelloSwiss2025" -batch "$username@$host_server" $Command
    } else {
        Write-Host "❌ PuTTY (plink) n'est pas installé" -ForegroundColor Red
        Write-Host "Tentative avec ssh natif..." -ForegroundColor Yellow

        # Créer un fichier temporaire avec le mot de passe
        $pwdFile = "$env:TEMP\ssh_pwd.txt"
        "HelloSwiss2025" | Out-File -FilePath $pwdFile -NoNewline

        # Utiliser ssh avec le mot de passe depuis le fichier
        cmd /c "type $pwdFile | ssh -o StrictHostKeyChecking=no $username@$host_server `"$Command`""

        Remove-Item $pwdFile -Force
    }
}

# Fonction pour upload avec SCP
function Copy-ToRemote {
    param(
        [string]$LocalFile,
        [string]$RemotePath
    )

    Write-Host "Upload: $LocalFile..." -ForegroundColor Yellow

    $pscp = "pscp.exe"
    if (Get-Command $pscp -ErrorAction SilentlyContinue) {
        echo "HelloSwiss2025" | & $pscp -pw "HelloSwiss2025" -batch "$LocalFile" "$username@${host_server}:$RemotePath"
    } else {
        Write-Host "❌ PuTTY (pscp) n'est pas installé, utilisation de scp..." -ForegroundColor Yellow

        # Utiliser scp natif (nécessite interaction manuelle)
        & scp -o StrictHostKeyChecking=no "$LocalFile" "$username@${host_server}:$RemotePath"
    }
}

try {
    # Upload des fichiers
    Copy-ToRemote -LocalFile "${local_deploy}analyze_users_prod.php" -RemotePath "$remote_path"
    Copy-ToRemote -LocalFile "${local_deploy}cleanup_users_prod.php" -RemotePath "$remote_path"

    Write-Host ""
    Write-Host "✓ Upload terminé avec succès" -ForegroundColor Green
    Write-Host ""

    # Analyser les utilisateurs
    Write-Host "=== ANALYSE DES UTILISATEURS ===" -ForegroundColor Cyan
    Invoke-SSHCommand -Command "cd $remote_path && php analyze_users_prod.php"

} catch {
    Write-Host "❌ Erreur: $_" -ForegroundColor Red
    exit 1
}
