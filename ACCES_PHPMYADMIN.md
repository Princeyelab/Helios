# 🔐 Accès à phpMyAdmin OVH - Guide Complet

## 🎯 Méthodes d'accès à phpMyAdmin

Il y a **3 méthodes** pour accéder à phpMyAdmin sur votre hébergement OVH :

---

## ✅ MÉTHODE 1 : Via l'Espace Client OVH (Recommandé)

### Étape par étape :

1. **Connectez-vous à l'espace client OVH**
   - URL : https://www.ovh.com/auth/
   - Identifiants : Votre compte OVH

2. **Accédez aux bases de données**
   - Dans le menu de gauche : **Web Cloud**
   - Cliquez sur **Hébergements**
   - Sélectionnez votre hébergement (celui qui contient fly-it.tech)

3. **Trouvez la base de données**
   - Onglet **Bases de données**
   - Vous devriez voir : `flyittahelios` sur le serveur `flyittamysql3`

4. **Cliquez sur les 3 points** (...) à droite de la base
   - Sélectionnez **"Accéder à phpMyAdmin"**
   - Une nouvelle fenêtre s'ouvre avec phpMyAdmin

5. **Connexion automatique ou manuelle**
   - Soit vous êtes connecté automatiquement
   - Soit entrez :
     - **Utilisateur** : `flyittahelios`
     - **Mot de passe** : `Helios2025##`

---

## 🌐 MÉTHODE 2 : URL Directe phpMyAdmin OVH

### URLs possibles selon le cluster :

Votre serveur MySQL est sur : `flyittamysql3.mysql.db` (cluster 031)

Essayez ces URLs dans l'ordre :

#### Option A : URL Standard OVH
```
https://phpmyadmin.cluster031.hosting.ovh.net/
```

#### Option B : URL Alternative
```
https://mysql3.cluster031.hosting.ovh.net/phpmyadmin/
```

#### Option C : URL Générique
```
https://phpmyadmin.ovh.net/
```

### Identifiants de connexion :
- **Serveur** : `flyittamysql3.mysql.db`
- **Utilisateur** : `flyittahelios`
- **Mot de passe** : `Helios2025##`

---

## 🔍 MÉTHODE 3 : Via SSH (Alternative)

Si vous ne trouvez pas phpMyAdmin, vous pouvez accéder aux données directement via SSH :

```bash
# Connexion SSH
ssh flyitta@ssh.cluster031.hosting.ovh.net
# Mot de passe: HelloSwiss2025

# Une fois connecté, accéder à MySQL
mysql -h flyittamysql3.mysql.db -u flyittahelios -p
# Mot de passe: Helios2025##

# Lister les bases de données
SHOW DATABASES;

# Utiliser la base Helios
USE flyittahelios;

# Voir les tables
SHOW TABLES;

# Compter les documents
SELECT COUNT(*) FROM documents;

# Voir quelques exemples
SELECT id, user_id, filename, original_name FROM documents LIMIT 5;
```

---

## 🚀 MÉTHODE RAPIDE : Export Direct via SSH

Si vous avez du mal avec phpMyAdmin, voici comment exporter directement :

```bash
# 1. Connexion SSH
ssh flyitta@ssh.cluster031.hosting.ovh.net
# Password: HelloSwiss2025

# 2. Export direct en JSON
mysql -h flyittamysql3.mysql.db -u flyittahelios -pHelios2025## flyittahelios -e "
SELECT
    id, user_id, uploaded_by, upload_type, filename, original_name,
    type, category, version, is_latest, file_size, mime_type,
    verification_status, verification_date, verified_by,
    expiry_date, created_at, archived,
    viewed_by_admin, viewed_by_user, viewed_by_employee,
    notification_sent, notification_id
FROM documents
ORDER BY id
" --batch --skip-column-names | awk '
BEGIN {
    print "["
    first = 1
}
{
    if (!first) print ","
    first = 0

    # Échapper les guillemets dans les champs
    gsub(/"/, "\\\"", $5)  # filename
    gsub(/"/, "\\\"", $6)  # original_name

    printf "{\"id\":%s,\"user_id\":%s,\"uploaded_by\":%s,\"upload_type\":\"%s\",\"filename\":\"%s\",\"original_name\":\"%s\",\"type\":\"%s\",\"category\":\"%s\",\"version\":%s,\"is_latest\":%s,\"file_size\":%s,\"mime_type\":\"%s\",\"verification_status\":\"%s\",\"created_at\":\"%s\",\"archived\":%s,\"viewed_by_admin\":%s,\"viewed_by_user\":%s,\"viewed_by_employee\":%s,\"notification_sent\":%s}",
    $1, $2, ($3=="NULL" ? "null" : $3), $4, $5, $6, $7, ($8=="NULL" ? "null" : "\""$8"\""), $9, $10, $11, $12, $13, $17, $18, $19, $20, $21, $22
}
END {
    print "\n]"
}
' > ~/documents_export.json

# 3. Vérifier le fichier
cat ~/documents_export.json | head -20
wc -l ~/documents_export.json

# 4. Sortir du SSH
exit

# 5. Télécharger le fichier (depuis votre machine Windows)
scp flyitta@ssh.cluster031.hosting.ovh.net:~/documents_export.json ./documents_export_prod.json
# Password: HelloSwiss2025
```

---

## 🛠️ Trouver l'URL phpMyAdmin si perdu

### Via l'espace client OVH :

1. Connectez-vous à https://www.ovh.com/manager/
2. Allez dans **Web Cloud** → **Hébergements**
3. Sélectionnez votre hébergement
4. Onglet **Informations générales**
5. Dans la section **Configuration**, vous trouverez :
   - Le cluster (ex: cluster031)
   - L'URL sera : `https://phpmyadmin.cluster031.hosting.ovh.net/`

### Via support OVH :

Si aucune méthode ne fonctionne :
- Chat/Ticket OVH : https://help.ovhcloud.com/
- Demandez : "Quelle est l'URL phpMyAdmin pour ma base flyittahelios ?"

---

## 📧 Informations de connexion récapitulatives

### Base de données de production :
```
Serveur MySQL : flyittamysql3.mysql.db
Base de données : flyittahelios
Utilisateur : flyittahelios
Mot de passe : Helios2025##
Port : 3306
```

### Serveur SSH :
```
Host : ssh.cluster031.hosting.ovh.net
User : flyitta
Password : HelloSwiss2025
Port : 22
```

---

## ✅ Vérification rapide

Pour tester si l'URL fonctionne, essayez cette commande :

```bash
# Test de connexion au serveur MySQL (depuis votre machine)
curl -I https://phpmyadmin.cluster031.hosting.ovh.net/
```

Si vous obtenez un code 200 ou 302, l'URL est bonne.

---

## 🎯 Une fois connecté à phpMyAdmin

Vous devriez voir :
- ✅ Panneau gauche : Liste des bases de données
- ✅ Base `flyittahelios` visible
- ✅ Cliquez dessus → Voir la liste des tables
- ✅ Table `documents` présente

**Passez ensuite à l'export** comme indiqué dans `EXPORT_PHPMYADMIN_GUIDE.md`

---

## 🚨 Problèmes courants

### ❌ "Accès refusé" ou "Access denied"
- Vérifiez le mot de passe : `Helios2025##`
- Vérifiez le serveur : `flyittamysql3.mysql.db`
- Vérifiez l'utilisateur : `flyittahelios`

### ❌ "Page introuvable" ou 404
- L'URL phpMyAdmin est incorrecte
- Utilisez l'espace client OVH (Méthode 1)
- Ou utilisez SSH (Méthode 3)

### ❌ "Serveur MySQL introuvable"
- Le serveur MySQL peut être temporairement indisponible
- Attendez quelques minutes et réessayez
- Vérifiez le statut OVH : https://web-cloud.status-ovhcloud.com/

---

## 💡 Recommandation Finale

**Si phpMyAdmin est difficile d'accès**, utilisez directement la **Méthode 3 (SSH Export Direct)** :
- ✅ Plus rapide (pas d'interface web)
- ✅ Plus fiable (ligne de commande)
- ✅ Export JSON automatique
- ✅ Pas besoin de chercher l'URL phpMyAdmin

**Commande ultra-rapide** :
```bash
ssh flyitta@ssh.cluster031.hosting.ovh.net "mysql -hflyittamysql3.mysql.db -uflyittahelios -pHelios2025## flyittahelios -e 'SELECT * FROM documents' --batch" | head -20
```

---

## 📞 Besoin d'aide ?

Si aucune méthode ne fonctionne :
1. Vérifiez vos accès OVH (espace client)
2. Contactez le support OVH
3. Ou utilisez 100% la méthode SSH (fonctionne toujours)

**Temps estimé : 5 minutes** ⏱️
