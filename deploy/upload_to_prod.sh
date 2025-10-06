#!/bin/bash
# Script d'upload vers la production

HOST="ssh.cluster031.hosting.ovh.net"
USER="flyitta"
REMOTE_PATH="/home/flyitta/www/internal/tools/helios/src/"
LOCAL_DEPLOY="C:/Users/tarik/Desktop/Helios/deploy/"

echo "=== Upload des scripts vers la production ==="
echo "Host: $HOST"
echo "User: $USER"
echo ""

# Upload des scripts
echo "Upload de analyze_users_prod.php..."
scp "${LOCAL_DEPLOY}analyze_users_prod.php" "$USER@$HOST:$REMOTE_PATH"

echo "Upload de cleanup_users_prod.php..."
scp "${LOCAL_DEPLOY}cleanup_users_prod.php" "$USER@$HOST:$REMOTE_PATH"

echo ""
echo "✓ Upload terminé"
