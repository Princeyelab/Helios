# Guide Manuel de Déploiement - Helios Production

## 🎯 Objectif
Nettoyer les utilisateurs en production et corriger les chemins de fichiers

## 📋 Ce qui a été préparé

✅ Scripts créés et testés en localhost
✅ Scripts uploadés en prod (`analyze_users_prod.php` et `cleanup_users_prod.php`)
✅ Corrections PathHelper prêtes
✅ Web executor créé

## 🚀 MÉTHODE RECOMMANDÉE: Via Web Executor

### Étape 1: Ouvrir le Web Executor

**URL:** https://internal.fly-it.tech/tools/helios/web_executor.php

**Token de sécurité:**
```
cleanup_2025_secure_token_67b093abe8ffe8cba715f6c65702e229
```

### Étape 2: URL complète

```
https://internal.fly-it.tech/tools/helios/web_executor.php?token=cleanup_2025_secure_token_67b093abe8ffe8cba715f6c65702e229
```

Si l'authentification HTTP est demandée:
- User: (celui de l'interface Helios ou admin du serveur)
- Pass: (mot de passe correspondant)

### Étape 3: Menu d'actions

Le web executor vous donne 3 options:
1. **📊 Analyser les utilisateurs** - Voir ce qui sera supprimé/modifié
2. **🧪 Nettoyage (DRY RUN)** - Simuler sans modifier
3. **⚠️ Nettoyage (RÉEL)** - Appliquer les modifications

### Étape 4: Procédure

1. Cliquer sur "Analyser les utilisateurs"
2. Vérifier la liste
3. Cliquer sur "Nettoyage (DRY RUN)"
4. Vérifier que tout est correct
5. Cliquer sur "Nettoyage (RÉEL)" et confirmer

---

## 🔧 MÉTHODE ALTERNATIVE: Via SSH avec PuTTY

Si le web executor ne fonctionne pas, utilisez PuTTY pour une session SSH persistante:

### Étape 1: Se connecter en SSH

```bash
Host: ssh.cluster031.hosting.ovh.net
User: flyitta
Password: HelloSwiss2025
```

### Étape 2: Aller dans le dossier

```bash
cd /home/flyitta/www/internal/tools/helios/src/
ls -la analyze_users_prod.php cleanup_users_prod.php
```

### Étape 3: Corriger le hostname de la BDD

```bash
sed -i "s/flyittadb.mysql.db/localhost/g" analyze_users_prod.php
sed -i "s/flyittadb.mysql.db/localhost/g" cleanup_users_prod.php
```

### Étape 4: Trouver PHP

```bash
# Essayer directement
php -v

# Ou avec le chemin complet
/usr/local/php8.2/bin/php -v
```

### Étape 5: Analyser les utilisateurs

```bash
php analyze_users_prod.php
# Ou
/usr/local/php8.2/bin/php analyze_users_prod.php
```

### Étape 6: Nettoyage DRY RUN

```bash
php cleanup_users_prod.php
```

Vérifier la sortie - aucune modification n'est appliquée

### Étape 7: Nettoyage RÉEL

Modifier le script:
```bash
nano cleanup_users_prod.php
# Ou
vi cleanup_users_prod.php
```

Changer ligne 14:
```php
$DRY_RUN = false;  // Mettre false au lieu de true
```

Exécuter:
```bash
php cleanup_users_prod.php
# Taper "yes" quand demandé
```

---

## 📦 UPLOAD DES CORRECTIONS PATHHELPER

### Via WinSCP:

1. **Ouvrir WinSCP**
2. **Se connecter:**
   - Protocole: SFTP
   - Hôte: ssh.cluster031.hosting.ovh.net
   - Utilisateur: flyitta
   - Mot de passe: HelloSwiss2025

3. **Synchroniser les fichiers:**

   Dossier local: `C:\Users\tarik\Desktop\Helios\src\`
   Dossier distant: `/home/flyitta/www/internal/tools/helios/src/`

4. **Fichiers à uploader:**
   - `helpers/PathHelper.php`
   - `Controllers/DocumentsController.php`
   - `Controllers/ProfileController.php`
   - `Controllers/ChatController.php`
   - `Controllers/RequestController.php`
   - `Controllers/CRAController.php`

### Méthode rapide:
Dans WinSCP, faire:
- Clic droit sur le dossier `src/` local
- "Synchronize..." → "Upload"
- Cocher "Preview changes"
- Valider

---

## 🧪 TESTS POST-DÉPLOIEMENT

### 1. Vérifier les utilisateurs

Se connecter à l'interface web:
- URL: https://internal.fly-it.tech/tools/helios/
- Email: tarik.gilani@fly-it.tech
- Password: Anais2016##

Aller dans "Utilisateurs" et vérifier:
- ✅ Plus de doublons @fly-it.tech (sauf Tarik admin)
- ✅ Alternants en France: Anis, Rayan, Gabriella
- ✅ Autres consultants en Suisse

### 2. Tester les documents

Pour plusieurs utilisateurs (ex: Baptiste AUBERT ID 2):
1. Aller dans Documents
2. Visualiser un document
3. Vérifier qu'il s'affiche (pas de 404)

### 3. Vérifier les CRA

1. Module CRA
2. Sélectionner un consultant
3. Vérifier que les CRA s'affichent

### 4. Vérifier les relations en BDD (optionnel)

Via SSH + MySQL:
```bash
mysql -u flyitta -p'HelloSwiss2025' flyitta -e "
SELECT COUNT(*) as orphan_cra
FROM cra c
LEFT JOIN users u ON c.consultant_id = u.id
WHERE u.id IS NULL;
"
```

Résultat attendu: `orphan_cra: 0`

---

## 🧹 NETTOYAGE FINAL

Une fois tout testé et validé:

### 1. Supprimer les scripts temporaires

Via SSH:
```bash
cd /home/flyitta/www/internal/tools/helios/src/
rm analyze_users_prod.php
rm cleanup_users_prod.php

cd /home/flyitta/www/internal/tools/helios/
rm web_executor.php
```

### 2. En localhost (optionnel)

```bash
cd C:/Users/tarik/Desktop/Helios/deploy/
rm analyze_users_prod.php
rm cleanup_users_prod.php
rm web_executor.php
rm auto_deploy.sh
rm upload_to_prod.sh
```

Garder uniquement `INSTRUCTIONS_DEPLOIEMENT.md` pour référence.

---

## 📊 RÉSUMÉ DES ACTIONS EFFECTUÉES

### ✅ En localhost
- Bug documents corrigé (chemins PathHelper)
- Tests de nettoyage effectués
- 18 users supprimés (doublons + tests)
- 25 users rattachés à la Suisse
- 3 alternants en France

### ✅ Scripts prêts pour prod
- `analyze_users_prod.php` - Analyse sans modification
- `cleanup_users_prod.php` - Nettoyage avec sécurités
- `web_executor.php` - Interface web pour exécution

### 📝 Ce qui sera fait en prod
- Suppression users @fly-it.tech (sauf Tarik admin)
- Rattachement consultants → Suisse
- Alternants (Anis, Rayan, Gabriella) → France
- Suppression en cascade: documents, payslips, CRA, notifications

---

## 🆘 TROUBLESHOOTING

### Problème: PHP introuvable en SSH

**Solution:** Utiliser le chemin complet:
```bash
/usr/local/php8.2/bin/php script.php
```

Ou essayer d'autres versions:
```bash
ls /usr/local/php*/bin/php
```

### Problème: Connexion MySQL échoue

**Vérifier le hostname:**
```bash
grep "host =" analyze_users_prod.php
```

Doit être `localhost` et NON `flyittadb.mysql.db`

### Problème: Documents toujours en 404

**Vérifier que les Controllers sont uploadés:**
```bash
ls -l /home/flyitta/www/internal/tools/helios/src/Controllers/DocumentsController.php
```

Date doit être récente (aujourd'hui)

### Problème: Web executor inaccessible

**Vérifier l'upload:**
```bash
ls -l /home/flyitta/www/internal/tools/helios/web_executor.php
```

Si manquant, uploader via WinSCP

---

## 📞 Contact

Pour toute question:
- Tarik GILANI: tarik.gilani@fly-it.tech

---

**⚠️ IMPORTANT:** Supprimer le web_executor.php après utilisation pour des raisons de sécurité !
