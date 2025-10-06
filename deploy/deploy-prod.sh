#!/bin/bash
# Script de déploiement automatique vers la production
# Usage: ./deploy-prod.sh

echo "🚀 Déploiement automatique vers PRODUCTION"
echo "=========================================="

# Configuration
WINSCP_PATH="/c/Program Files (x86)/WinSCP/WinSCP.com"
SSH_HOST="ssh.cluster031.hosting.ovh.net"
SSH_USER="flyitta"
SSH_PASS="HelloSwiss2025"
REMOTE_BASE="/home/flyitta/www/internal/tools/helios"

# Vérifier que WinSCP existe
if [ ! -f "$WINSCP_PATH" ]; then
    echo "❌ WinSCP non trouvé à: $WINSCP_PATH"
    exit 1
fi

# Récupérer les fichiers modifiés
echo -e "\n📋 Récupération des fichiers modifiés..."
MODIFIED_FILES=$(git diff --name-only HEAD)
STAGED_FILES=$(git diff --cached --name-only)

# Combiner et dédupliquer
ALL_FILES=$(echo -e "$MODIFIED_FILES\n$STAGED_FILES" | sort -u | grep -v '^$')

if [ -z "$ALL_FILES" ]; then
    echo "✅ Aucun fichier modifié à déployer"
    exit 0
fi

echo -e "\n📦 Fichiers à déployer:"
echo "$ALL_FILES" | sed 's/^/   - /'

# Créer le script WinSCP
SCRIPT_FILE="winscp-deploy-temp.txt"
cat > "$SCRIPT_FILE" << EOF
option batch on
option confirm off
open sftp://$SSH_USER:$SSH_PASS@$SSH_HOST -hostkey=*
EOF

# Ajouter les commandes put pour chaque fichier
while IFS= read -r file; do
    if [ -f "$file" ]; then
        local_path="${file//\//\\}"
        remote_path="$REMOTE_BASE/${file//\\/\/}"
        echo "put \"$local_path\" \"$remote_path\"" >> "$SCRIPT_FILE"
    fi
done <<< "$ALL_FILES"

echo "exit" >> "$SCRIPT_FILE"

echo -e "\n🔄 Déploiement en cours..."

# Exécuter WinSCP via PowerShell
WINSCP_WIN=$(cygpath -w "$WINSCP_PATH" 2>/dev/null || echo "C:\\Program Files (x86)\\WinSCP\\WinSCP.com")
SCRIPT_WIN=$(cygpath -w "$SCRIPT_FILE" 2>/dev/null || echo "$SCRIPT_FILE")
powershell.exe -Command "& '$WINSCP_WIN' /script='$SCRIPT_WIN'" 2>&1

if [ $? -eq 0 ]; then
    echo -e "\n✅ Déploiement réussi!"
else
    echo -e "\n❌ Erreur lors du déploiement"
fi

# Nettoyer
rm -f "$SCRIPT_FILE"

echo -e "\n=========================================="
echo "✨ Terminé!"
