# 📊 Export des Documents depuis phpMyAdmin - Guide Complet

## 🎯 Objectif
Exporter les données de la table `documents` depuis la base de données de production pour les importer en local.

---

## 📝 ÉTAPE 1 : Accéder à phpMyAdmin de Production

### Informations de connexion

Vous avez **2 possibilités** pour accéder à phpMyAdmin :

#### Option A : Via l'URL directe OVH

1. **URL habituelle OVH** :
   - `https://phpmyadmin.cluster031.hosting.ovh.net/`
   - ou depuis votre espace client OVH → Base de données → phpMyAdmin

2. **Identifiants** :
   - **Utilisateur** : `flyittahelios`
   - **Mot de passe** : `Helios2025##`
   - **Serveur** : `flyittamysql3.mysql.db` (ou laisser vide si pré-rempli)

#### Option B : Via le site de production

Si vous avez un phpMyAdmin installé sur le serveur :
- `https://your-domain.fly-it.tech/internal/tools/phpmyadmin/`

### 🔐 Une fois connecté, vous devriez voir :
- La liste des bases de données dans le panneau de gauche
- La base **`flyittahelios`** devrait être visible

---

## 📂 ÉTAPE 2 : Naviguer vers la table documents

1. **Cliquez sur la base de données** `flyittahelios` dans le panneau de gauche

2. **Trouvez la table** `documents` dans la liste des tables
   - Elle devrait contenir plusieurs dizaines/centaines de lignes

3. **Cliquez sur la table** `documents`
   - Vous verrez la structure de la table

4. **(Optionnel) Aperçu des données** :
   - Cliquez sur l'onglet **"Afficher"** (ou "Browse")
   - Vérifiez que vous voyez bien les données (colonnes : id, user_id, filename, original_name, etc.)

---

## 💾 ÉTAPE 3 : Exporter les données

### Méthode Complète (Recommandée)

1. **Cliquez sur l'onglet "Exporter"** (en haut)

2. **Choisir le format d'export** :
   - ✅ **Format : JSON**

   ![Format JSON](https://i.imgur.com/example.png)

3. **Options d'export** :
   - Méthode : **Personnalisée - afficher toutes les options possibles**
   - Format : **JSON**

4. **Colonnes à exporter** (Important ⚠️) :
   - ✅ Cochez TOUTES les colonnes ou laissez "Sélectionner tout"
   - Assurez-vous que ces colonnes sont incluses :
     - `id`
     - `user_id`
     - `uploaded_by`
     - `upload_type`
     - `filename`
     - `original_name`
     - `type`
     - `category`
     - `version`
     - `is_latest`
     - `file_size`
     - `mime_type`
     - `verification_status`
     - `created_at`
     - `archived`
     - `viewed_by_admin`
     - `viewed_by_user`
     - `viewed_by_employee`
     - `notification_sent`

5. **Options JSON** :
   - ✅ Cochez "Inclure les noms de colonnes"
   - ✅ Format : **Pretty Print** (si disponible, pour une meilleure lisibilité)

6. **Cliquez sur "Exécuter"** en bas de la page

### Méthode Rapide (Alternative)

Si vous ne voyez pas toutes ces options :

1. Cliquez sur l'onglet **"Exporter"**
2. Méthode : **Rapide**
3. Format : **JSON**
4. Cliquez **"Exécuter"**

---

## 💿 ÉTAPE 4 : Sauvegarder le fichier

1. **Le téléchargement démarre automatiquement**
   - Fichier nommé : `flyittahelios_documents.json` ou similaire

2. **Déplacez le fichier** dans le dossier Helios :
   ```
   C:\Users\mbi\OneDrive\Bureau\helios\Helios-master\
   ```

3. **Renommez le fichier** en :
   ```
   documents_export_prod.json
   ```

4. **Vérifiez le contenu** (ouvrir avec un éditeur de texte) :
   - Le fichier doit commencer par `[` ou `{`
   - Vous devez voir des objets JSON avec les champs : `id`, `user_id`, `filename`, etc.
   - Exemple attendu :
   ```json
   [
     {
       "id": "1",
       "user_id": "1",
       "filename": "CNI_1_2024_123456.pdf",
       "original_name": "Carte d'identité",
       "type": "contract",
       "category": "identity",
       ...
     },
     {
       "id": "2",
       ...
     }
   ]
   ```

---

## ✅ ÉTAPE 5 : Vérification

### Vérifier le fichier JSON

```bash
# Depuis le dossier Helios
# Compter le nombre de documents
cat documents_export_prod.json | grep -o '"id"' | wc -l

# Voir les premiers documents
head -50 documents_export_prod.json

# Vérifier que le JSON est valide
php -r "json_decode(file_get_contents('documents_export_prod.json')); echo 'JSON valide\n';"
```

### Statistiques attendues

Le fichier devrait contenir :
- **Au minimum** : Quelques dizaines de documents
- **Taille du fichier** : Entre 50 KB et plusieurs MB selon le nombre de documents

---

## 🚨 Problèmes Courants & Solutions

### ❌ Erreur : "Aucune donnée à exporter"

**Cause** : La table `documents` est vide ou vous êtes sur la mauvaise base

**Solution** :
1. Vérifiez que vous êtes bien sur la base `flyittahelios`
2. Cliquez sur "Afficher" pour voir s'il y a des données
3. Si la table est vide, les documents sont peut-être dans une autre table (cherchez `employee_documents`, `user_documents`, etc.)

### ❌ Erreur : "Accès refusé" ou "Permission denied"

**Cause** : Droits insuffisants

**Solution** :
1. Vérifiez les identifiants de connexion
2. Essayez avec l'utilisateur **root** si vous avez accès :
   - User: `root` (ou le compte admin OVH)
   - Pass: Demandez au responsable technique

### ❌ Le fichier est vide ou contient `[]`

**Cause** : Filtres actifs ou table vide

**Solution** :
1. Vérifiez l'onglet "Afficher" pour voir les données
2. Supprimez tout filtre actif (bouton "Réinitialiser")
3. Essayez d'exporter à nouveau

### ❌ Format JSON invalide

**Cause** : Caractères spéciaux mal encodés

**Solution** :
1. Lors de l'export, choisir **Encodage : UTF-8**
2. Cocher "Échapper les caractères spéciaux"

### ❌ Fichier trop gros (timeout)

**Cause** : Trop de documents (>10 000)

**Solution** : Exporter par lots
```sql
-- Dans l'onglet SQL de phpMyAdmin
SELECT * FROM documents WHERE id BETWEEN 1 AND 1000;
-- Exporter ce résultat
-- Puis :
SELECT * FROM documents WHERE id BETWEEN 1001 AND 2000;
-- etc.
```

---

## 🔄 Alternative : Export via SQL

Si l'export JSON ne fonctionne pas, utilisez cette méthode :

1. **Allez dans l'onglet "SQL"** de phpMyAdmin

2. **Collez cette requête** :
```sql
SELECT
    id, user_id, uploaded_by, upload_type, filename, original_name,
    type, category, version, is_latest, file_size, mime_type,
    verification_status, created_at, archived,
    viewed_by_admin, viewed_by_user, viewed_by_employee,
    notification_sent
FROM documents
ORDER BY id;
```

3. **Exécutez la requête**

4. **En bas des résultats**, cliquez sur "Exporter"
   - Format : **JSON**
   - Cliquez "Exécuter"

---

## 📞 Besoin d'aide supplémentaire ?

Si vous ne trouvez pas phpMyAdmin ou n'arrivez pas à vous connecter :

### Méthode SSH Alternative

```bash
# Connectez-vous en SSH
ssh flyitta@ssh.cluster031.hosting.ovh.net
# Mot de passe: HelloSwiss2025

# Une fois connecté, exportez directement :
mysql -hflyittamysql3.mysql.db -uflyittahelios -pHelios2025## flyittahelios \
  -e "SELECT * FROM documents" \
  --batch --skip-column-names > documents_raw.txt

# Convertir en JSON (méthode simple)
php -r '
$lines = file("documents_raw.txt");
$data = [];
foreach ($lines as $line) {
    $fields = explode("\t", trim($line));
    $data[] = [
        "id" => $fields[0],
        "user_id" => $fields[1],
        "uploaded_by" => $fields[2],
        "upload_type" => $fields[3],
        "filename" => $fields[4],
        "original_name" => $fields[5],
        "type" => $fields[6],
        "category" => $fields[7],
        "file_size" => $fields[10],
        "created_at" => $fields[18]
    ];
}
echo json_encode($data, JSON_PRETTY_PRINT);
' > documents_export.json

# Vérifier
cat documents_export.json | head

# Sortir
exit

# Télécharger le fichier
scp flyitta@ssh.cluster031.hosting.ovh.net:~/documents_export.json ./documents_export_prod.json
```

---

## ✨ Une fois l'export terminé

Vous êtes prêt pour la suite ! Passez à l'étape suivante :

```bash
# Vérifier que le fichier est bien là
ls -lh documents_export_prod.json

# Lancer l'import
php import_documents_db_only.php
```

---

## 📋 Checklist

- [ ] Connexion à phpMyAdmin réussie
- [ ] Base de données `flyittahelios` trouvée
- [ ] Table `documents` visible avec des données
- [ ] Export JSON réalisé
- [ ] Fichier `documents_export_prod.json` créé dans le dossier Helios
- [ ] Fichier JSON vérifié (contient des données valides)
- [ ] Prêt pour l'import avec `import_documents_db_only.php`

**Temps estimé : 5-10 minutes** ⏱️
