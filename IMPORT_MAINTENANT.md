# 🚀 Import Immédiat des Documents - Guide Pas à Pas

## Méthode Rapide (15-20 minutes)

### ÉTAPE 1: Exporter les données de production (5 min)

#### Option A: Via Ligne de Commande (Recommandé)

Ouvrez un terminal et exécutez:

```bash
ssh flyitta@ssh.cluster031.hosting.ovh.net
# Mot de passe: HelloSwiss2025

# Une fois connecté, exécutez:
mysql -hflyittamysql3.mysql.db -uflyittahelios -pHelios2025## flyittahelios \
  -e "SELECT * FROM documents" \
  --batch --skip-column-names | \
  awk 'BEGIN {print "["}
       {
         if (NR>1) print ",";
         gsub(/"/, "\\\"",$5); gsub(/"/, "\\\"",$6);
         printf "{\"id\":%s,\"user_id\":%s,\"uploaded_by\":%s,\"upload_type\":\"%s\",\"filename\":\"%s\",\"original_name\":\"%s\",\"type\":\"%s\",\"category\":\"%s\",\"version\":%s,\"is_latest\":%s,\"file_size\":%s,\"mime_type\":\"%s\",\"verification_status\":\"%s\",\"created_at\":\"%s\",\"archived\":%s,\"viewed_by_admin\":%s,\"viewed_by_user\":%s,\"viewed_by_employee\":%s,\"notification_sent\":%s}",
         $1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13,$19,$20,$21,$22,$24,$25
       }
       END {print "\n]"}' \
  > documents_export.json

# Vérifier le fichier
wc -l documents_export.json
cat documents_export.json | head -20

# Sortir du SSH
exit
```

Puis téléchargez le fichier:
```bash
scp flyitta@ssh.cluster031.hosting.ovh.net:~/documents_export.json ./temp_documents_export.json
```

#### Option B: Via phpMyAdmin (Plus Simple)

1. Connectez-vous à phpMyAdmin de production
2. Base: `flyittahelios`
3. Table: `documents`
4. Cliquez "Exporter" → Format "JSON"
5. Sauvegardez comme `temp_documents_export.json` dans le dossier Helios

---

### ÉTAPE 2: Télécharger les fichiers physiques (10 min)

#### Via WinSCP (Recommandé pour Windows)

1. **Télécharger WinSCP**: https://winscp.net/eng/download.php

2. **Configurer la connexion**:
   - Protocol: SFTP
   - Host: `ssh.cluster031.hosting.ovh.net`
   - Port: 22
   - Username: `flyitta`
   - Password: `HelloSwiss2025`

3. **Synchroniser les dossiers**:
   - **Remote (à droite)**: `/home/flyitta/www/internal/tools/helios/uploads/documents/`
   - **Local (à gauche)**: `C:\Users\mbi\OneDrive\Bureau\helios\Helios-master\uploads\documents\`

4. **Lancer la synchro**:
   - Clic droit sur le dossier distant
   - "Synchronize..." → Direction: Remote → Local
   - Options: ✅ Synchronize files + ✅ Mirror mode
   - Cliquer "OK"

**⏱️ Temps estimé**: 5-10 min selon le nombre/taille des fichiers

---

### ÉTAPE 3: Importer dans la BDD locale (2 min)

Une fois les 2 étapes précédentes terminées, exécutez ce script:

```bash
# Depuis le dossier Helios
php import_documents_db_only.php
```

Ou si le fichier JSON a été téléchargé avec un nom différent:
```bash
mv temp_documents_export.json documents_export_prod.json
php import_documents_db_only.php
```

---

### ÉTAPE 4: Vérifier l'import (2 min)

```bash
# Vérifier la BDD
docker exec helios-mysql mysql -uroot -proot_super_secure_password_2025 helios_db \
  -e "SELECT COUNT(*) as total,
      COUNT(DISTINCT user_id) as users,
      SUM(file_size) as total_size
      FROM documents;"

# Vérifier les fichiers
find uploads/documents/ -type f | wc -l

# Lister les dossiers utilisateurs
ls -la uploads/documents/
```

---

## 🎯 Test dans l'Interface

1. Ouvrez http://localhost

2. Connectez-vous:
   - Email: `tarik.gilani@fly-it.tech`
   - Password: `Anais2016##`

3. Cliquez sur "Documents" dans le menu

4. Vérifiez:
   - ✅ Les employés s'affichent
   - ✅ Les documents par employé
   - ✅ Le téléchargement fonctionne (cliquer sur un document)
   - ✅ Les icônes correspondent aux types

---

## 📊 Commandes Utiles

### Statistiques

```sql
-- Compter par type
SELECT type, category, COUNT(*) as count
FROM documents
GROUP BY type, category;

-- Compter par utilisateur
SELECT u.first_name, u.last_name, COUNT(d.id) as nb_docs
FROM users u
LEFT JOIN documents d ON u.id = d.user_id
GROUP BY u.id
ORDER BY nb_docs DESC;

-- Documents récents
SELECT user_id, filename, original_name, created_at
FROM documents
ORDER BY created_at DESC
LIMIT 10;
```

### Nettoyage

```bash
# Supprimer les documents de test (si nécessaire)
docker exec helios-mysql mysql -uroot -proot_super_secure_password_2025 helios_db \
  -e "DELETE FROM documents WHERE uploaded_by = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR);"

# Vérifier l'espace disque
du -sh uploads/documents/

# Compter les fichiers par utilisateur
for dir in uploads/documents/*/; do
    echo "$dir: $(find "$dir" -type f | wc -l) fichiers"
done
```

---

## ⚠️ Troubleshooting

### Problème: "Fichier introuvable" lors de l'affichage

**Solution**: Vérifier les chemins dans DocumentsController.php (lignes 340-363)

```bash
# Vérifier qu'un fichier spécifique existe
ls -la uploads/documents/1/CNI_1_2024_*.pdf
```

### Problème: Documents non affichés

**Solution**: Vérifier l'API

```bash
# Depuis le navigateur, Console (F12):
fetch('/api/documents/list')
  .then(r => r.json())
  .then(data => console.log(data));
```

### Problème: Permission denied

```bash
# Donner les droits
chmod -R 755 uploads/documents/
```

---

## 🎬 Ordre d'Exécution Recommandé

1. ✅ **Préparation**: Créer dossier temp_import
2. ✅ **Export BDD**: SSH + MySQL ou phpMyAdmin → `temp_documents_export.json`
3. ✅ **Download Files**: WinSCP sync remote → local
4. ✅ **Import BDD**: `php import_documents_db_only.php`
5. ✅ **Vérification**: SQL count + find count
6. ✅ **Test Interface**: http://localhost/documents

---

## 📝 Checklist Complète

- [ ] Fichier `temp_documents_export.json` téléchargé (Étape 1)
- [ ] Dossier `uploads/documents/` synchronisé avec la prod (Étape 2)
- [ ] Script d'import exécuté avec succès (Étape 3)
- [ ] Nombre de documents en BDD vérifié (Étape 4)
- [ ] Nombre de fichiers physiques vérifié (Étape 4)
- [ ] Interface testée - documents visibles (Test)
- [ ] Téléchargement d'un document testé (Test)
- [ ] Scripts temporaires supprimés (Nettoyage)

---

**✨ Une fois terminé, vous aurez tous les documents de production accessibles en local !**

Temps total estimé: **15-20 minutes**
