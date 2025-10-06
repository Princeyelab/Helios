#!/bin/bash

# Script de déploiement automatisé avec mot de passe intégré
# ⚠️ Ce fichier contient le mot de passe - NE PAS COMMITER

SSH_HOST="ssh.cluster031.hosting.ovh.net"
SSH_USER="flyitta"
SSH_PASS="HelloSwiss2025"
REMOTE_PATH="/home/flyitta/www/internal/tools/helios"

echo "╔═══════════════════════════════════════════════════════╗"
echo "║  DÉPLOIEMENT AUTOMATISÉ - PRODUCTION HELIOS          ║"
echo "╚═══════════════════════════════════════════════════════╝"
echo ""

# Fonction pour exécuter une commande SSH avec mot de passe
ssh_exec() {
    sshpass -p "$SSH_PASS" ssh -o StrictHostKeyChecking=no "$SSH_USER@$SSH_HOST" "$1"
}

# Fonction pour uploader un fichier
scp_upload() {
    local_file="$1"
    remote_file="$2"
    sshpass -p "$SSH_PASS" scp -o StrictHostKeyChecking=no "$local_file" "$SSH_USER@$SSH_HOST:$remote_file"
}

# Vérifier si sshpass est installé
if ! command -v sshpass &> /dev/null; then
    echo "❌ sshpass n'est pas installé"
    echo "Installation avec: apt install sshpass (Linux) ou brew install sshpass (Mac)"
    echo ""
    echo "Alternative: Utilisation du web executor"
    echo "URL: https://internal.fly-it.tech/tools/helios/web_executor.php"
    echo "Token: cleanup_2025_secure_token_$(echo -n 'HelloSwiss2025' | md5sum | cut -d' ' -f1)"
    exit 1
fi

# Étape 1: Upload des scripts
echo "📤 Étape 1: Upload des scripts..."
scp_upload "C:/Users/tarik/Desktop/Helios/deploy/analyze_users_prod.php" "$REMOTE_PATH/src/analyze_users_prod.php"
scp_upload "C:/Users/tarik/Desktop/Helios/deploy/cleanup_users_prod.php" "$REMOTE_PATH/src/cleanup_users_prod.php"
scp_upload "C:/Users/tarik/Desktop/Helios/deploy/web_executor.php" "$REMOTE_PATH/web_executor.php"
echo "✓ Scripts uploadés"
echo ""

# Étape 2: Correction du hostname
echo "🔧 Étape 2: Correction du hostname de la BDD..."
ssh_exec "cd $REMOTE_PATH/src && sed -i \"s/flyittadb.mysql.db/localhost/g\" analyze_users_prod.php cleanup_users_prod.php"
echo "✓ Hostname corrigé"
echo ""

# Étape 3: Analyse des utilisateurs
echo "📊 Étape 3: Analyse des utilisateurs..."
ssh_exec "cd $REMOTE_PATH/src && /usr/local/php8.2/bin/php analyze_users_prod.php"
echo ""

# Étape 4: Nettoyage DRY RUN
echo "🧪 Étape 4: Nettoyage (DRY RUN)..."
ssh_exec "cd $REMOTE_PATH/src && /usr/local/php8.2/bin/php cleanup_users_prod.php"
echo ""

echo "✅ Déploiement terminé"
echo ""
echo "Pour continuer:"
echo "1. Si le DRY RUN est OK, modifier \$DRY_RUN = false dans cleanup_users_prod.php"
echo "2. Ré-exécuter le script pour appliquer les modifications"
echo ""
echo "Ou utiliser le web executor:"
echo "URL: https://internal.fly-it.tech/tools/helios/web_executor.php?token=cleanup_2025_secure_token_$(echo -n 'HelloSwiss2025' | md5sum | cut -d' ' -f1)"
