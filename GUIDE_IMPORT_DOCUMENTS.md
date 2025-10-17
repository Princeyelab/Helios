# Guide d'Import des Documents depuis la Production

## 🎯 Objectif
Importer tous les documents des employés depuis la base de données de production vers localhost pour pouvoir les afficher dans l'interface.

## 📋 Prérequis
- Docker Desktop en cours d'exécution
- Les containers Helios actifs (`docker-compose up -d`)
- Accès SSH à la production OVH
- WinSCP ou FileZilla (pour copier les fichiers)

## 🔧 Méthode Recommandée : Import en 2 étapes

### Étape 1 : Export depuis la production

#### Option A : Via SSH Direct

```bash
# Se connecter en SSH à la production
ssh flyitta@ssh.cluster031.hosting.ovh.net
# Mot de passe: HelloSwiss2025

# Une fois connecté, exporter les documents en JSON
mysql -hflyittamysql3.mysql.db -uflyittahelios -pHelios2025## flyittahelios \
  -e "SELECT * FROM documents" --batch --skip-column-names | \
  awk 'BEGIN {print "["} {if (NR>1) print ","; printf "{\"id\":%s,\"user_id\":%s,\"filename\":\"%s\",\"original_name\":\"%s\",\"type\":\"%s\",\"category\":\"%s\",\"created_at\":\"%s\"}", $1,$2,$4,$5,$7,$8,$19} END {print "\n]"}' \
  > /home/flyitta/documents_export.json

# Télécharger le fichier JSON
exit

# Depuis votre machine Windows
scp flyitta@ssh.cluster031.hosting.ovh.net:/home/flyitta/documents_export.json ./documents_export_prod.json
```

#### Option B : Via phpMyAdmin de Production

1. Connectez-vous à phpMyAdmin de production:
   - URL: Demander l'URL au client ou vérifier dans les accès OVH
   - Base: `flyittahelios`
   - User: `flyittahelios`
   - Pass: `Helios2025##`

2. Sélectionnez la table `documents`

3. Cliquez sur "Exporter"

4. Choisissez format **JSON**

5. Sauvegardez le fichier comme `documents_export_prod.json` dans le dossier Helios

#### Option C : Requête SQL Manuelle

```sql
-- Exécuter cette requête en production et copier les résultats
SELECT
    id, user_id, uploaded_by, upload_type, filename, original_name,
    type, category, version, is_latest, file_size, mime_type,
    verification_status, created_at, archived,
    viewed_by_admin, viewed_by_user, viewed_by_employee, notification_sent
FROM documents
ORDER BY id;
```

### Étape 2 : Import dans localhost

Une fois que vous avez le fichier `documents_export_prod.json`:

```bash
# Depuis le dossier Helios, exécuter le script d'import
php import_documents_db_only.php
```

Le script va:
- ✅ Lire le fichier JSON
- ✅ Se connecter à la BDD locale
- ✅ Insérer chaque document dans la table `documents`
- ✅ Éviter les doublons
- ✅ Afficher un résumé

### Étape 3 : Copier les fichiers physiques

Les métadonnées sont maintenant dans la BDD, mais il faut copier les fichiers physiques.

#### Via WinSCP (Recommandé)

1. **Télécharger WinSCP**: https://winscp.net/

2. **Configuration de la connexion**:
   - Protocol: SFTP
   - Host: `ssh.cluster031.hosting.ovh.net`
   - Port: 22
   - User: `flyitta`
   - Password: `HelloSwiss2025`

3. **Copier les dossiers**:
   - **Remote (Production)**: `/home/flyitta/www/internal/tools/helios/uploads/documents/`
   - **Local**: `C:\Users\mbi\OneDrive\Bureau\helios\Helios-master\uploads\documents\`

4. **Synchroniser**:
   - Clic droit sur le dossier distant → "Synchronize"
   - Direction: Remote → Local
   - Mode: Synchronize files
   - ✅ Lancer la synchronisation

#### Via FileZilla

1. **Télécharger FileZilla**: https://filezilla-project.org/

2. **Configuration**:
   - Host: `sftp://ssh.cluster031.hosting.ovh.net`
   - Username: `flyitta`
   - Password: `HelloSwiss2025`
   - Port: 22

3. **Copier**:
   - Naviguer vers `/home/flyitta/www/internal/tools/helios/uploads/documents/`
   - Télécharger tout le contenu vers `uploads/documents/`

#### Via SCP (Ligne de commande)

```bash
# Depuis le dossier Helios
scp -r flyitta@ssh.cluster031.hosting.ovh.net:/home/flyitta/www/internal/tools/helios/uploads/documents/* ./uploads/documents/
```

## 🧪 Vérification

### 1. Vérifier la BDD

```bash
# Compter les documents importés
docker exec helios-mysql mysql -uroot -proot_super_secure_password_2025 helios_db \
  -e "SELECT COUNT(*) as total FROM documents;"

# Voir quelques exemples
docker exec helios-mysql mysql -uroot -proot_super_secure_password_2025 helios_db \
  -e "SELECT id, user_id, filename, original_name FROM documents LIMIT 10;"
```

### 2. Vérifier les fichiers

```bash
# Lister les dossiers utilisateurs
ls -la uploads/documents/

# Compter les fichiers
find uploads/documents/ -type f | wc -l
```

### 3. Tester dans l'interface

1. Démarrer les containers:
```bash
docker-compose up -d
```

2. Se connecter:
   - URL: http://localhost
   - Email: tarik.gilani@fly-it.tech
   - Password: Anais2016##

3. Naviguer vers la page **Documents**

4. Vérifier:
   - ✅ Les documents s'affichent
   - ✅ Les icônes et catégories sont correctes
   - ✅ Le téléchargement fonctionne
   - ✅ La prévisualisation fonctionne

## 📊 Structure des dossiers

```
uploads/
└── documents/
    ├── 1/                    # user_id = 1
    │   ├── CNI_1_2024_xxx.pdf
    │   ├── RIB_1_2024_xxx.pdf
    │   └── ...
    ├── 2/                    # user_id = 2
    │   ├── VITALE_2_2024_xxx.pdf
    │   └── ...
    └── ...
```

## 🔍 Troubleshooting

### Problème : "Aucun document trouvé"

**Vérifier la BDD**:
```sql
SELECT * FROM documents WHERE user_id = 1;
```

**Vérifier les fichiers**:
```bash
ls uploads/documents/1/
```

### Problème : "Fichier introuvable" lors de l'affichage

Le contrôleur cherche les fichiers dans cet ordre:
1. `uploads/documents/{user_id}/{filename}`
2. `uploads/documents/{filename}`
3. Ancienne structure avec nom d'utilisateur

**Vérifier les chemins** dans DocumentsController.php:316-363

### Problème : "Permission denied"

```bash
# Donner les droits d'écriture sur uploads
chmod -R 755 uploads/
chown -R www-data:www-data uploads/  # Linux
```

### Problème : Extension SSH2 manquante

Si le script `import_documents_simple.php` échoue:

```bash
# Windows: Télécharger php_ssh2.dll
# https://pecl.php.net/package/ssh2

# Linux
sudo apt-get install php-ssh2
```

## 📝 Scripts disponibles

| Script | Usage | Description |
|--------|-------|-------------|
| `import_documents_db_only.php` | ⭐ **Recommandé** | Import métadonnées uniquement (+ copie manuelle fichiers) |
| `import_documents_simple.php` | Avancé | Import complet via SSH2 (nécessite extension) |
| `import_documents_from_prod.php` | Docker | À exécuter dans le container PHP |

## ✅ Checklist finale

- [ ] Fichier `documents_export_prod.json` créé
- [ ] Script `import_documents_db_only.php` exécuté avec succès
- [ ] Dossier `uploads/documents/` copié depuis la production
- [ ] Documents visibles dans la BDD (`SELECT COUNT(*)`)
- [ ] Fichiers présents dans `uploads/documents/`
- [ ] Interface web testée (connexion + page documents)
- [ ] Téléchargement d'un document testé
- [ ] Scripts temporaires supprimés

## 🗑️ Nettoyage après import

```bash
# Supprimer les scripts d'import temporaires
rm import_documents_*.php
rm documents_export_prod.json

# Garder seulement le guide
# GUIDE_IMPORT_DOCUMENTS.md
```

## 📞 Support

En cas de problème:
1. Vérifier les logs Docker: `docker-compose logs -f php`
2. Vérifier les logs nginx: `docker-compose logs -f nginx`
3. Consulter la page documents dans le navigateur (F12 Console)
4. Vérifier les permissions des dossiers

---

**✨ Une fois l'import terminé avec succès, tous les documents des employés seront disponibles dans l'interface Helios en localhost !**
