# 🚀 Déploiement Automatique en Production

## Scripts disponibles

### 1. **deploy-prod.sh** (Bash - Recommandé)
```bash
./deploy-prod.sh
```

### 2. **deploy-prod.ps1** (PowerShell)
```powershell
.\deploy-prod.ps1
```

## Fonctionnement

Les scripts détectent automatiquement **tous les fichiers modifiés** (staged ou non) et les déploient en production via WinSCP.

### Ce qu'ils font :
1. 📋 Détectent les fichiers modifiés avec `git diff`
2. 📦 Listent les fichiers à déployer
3. 🔄 Uploadent automatiquement vers la prod via WinSCP
4. ✅ Affichent le résultat

### Configuration
- **Serveur** : ssh.cluster031.hosting.ovh.net
- **User** : flyitta
- **Password** : HelloSwiss2025 (inclus dans le script)
- **Path** : /home/flyitta/www/internal/tools/helios

## Workflow recommandé

```bash
# 1. Faire vos modifications
vim src/Controllers/MonController.php

# 2. Tester en local
docker-compose up

# 3. Commiter
git add .
git commit -m "fix: ma correction"

# 4. Déployer en prod
./deploy-prod.sh

# 5. Push sur GitHub
git push
```

## Exemple de sortie

```
🚀 Déploiement automatique vers PRODUCTION
==========================================

📋 Récupération des fichiers modifiés...

📦 Fichiers à déployer:
   - src/Controllers/CRAController.php
   - src/Views/cra.phtml
   - src/Views/users.phtml

🔄 Déploiement en cours...
src\Controllers\CRAController.php     |    69 KB |  325,4 KB/s | binary | 100%
src\Views\cra.phtml                   |   108 KB |  425,1 KB/s | binary | 100%
src\Views\users.phtml                 |    98 KB |  387,2 KB/s | binary | 100%

✅ Déploiement réussi!

==========================================
✨ Terminé!
```

## Notes importantes

- ⚠️ Le mot de passe est en clair dans le script (à ne pas commit en prod réel)
- 🔒 Le script utilise WinSCP avec `-hostkey=*` (accepte toutes les clés)
- 🚫 Le script temporaire `winscp-deploy-temp.txt` est auto-nettoyé
- ✅ Compatible Windows (Git Bash) et PowerShell

## Dépendances

- **WinSCP** installé dans `C:\Program Files (x86)\WinSCP\`
- **Git** pour détecter les fichiers modifiés
- **Bash** (Git Bash) ou **PowerShell**
