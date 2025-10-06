# Instructions de déploiement - Nettoyage des utilisateurs

## 📋 Prérequis

- WinSCP installé
- Accès SSH au serveur de production
- Accès au serveur: `ssh.cluster031.hosting.ovh.net`
- User: `flyitta`
- Password: `HelloSwiss2025`

## 🚀 ÉTAPE 1: Upload du script en production

### Via WinSCP:

1. Ouvrir WinSCP
2. Se connecter au serveur:
   - Protocole: SFTP
   - Hôte: `ssh.cluster031.hosting.ovh.net`
   - Utilisateur: `flyitta`
   - Mot de passe: `HelloSwiss2025`

3. Naviguer vers le dossier: `/home/flyitta/www/internal/tools/helios/src/`

4. Uploader les fichiers suivants depuis `C:\Users\tarik\Desktop\Helios\deploy\`:
   - `cleanup_users_prod.php`
   - `analyze_users_prod.php`

## 🔍 ÉTAPE 2: Analyse en production (DRY RUN)

Se connecter en SSH:
```bash
ssh flyitta@ssh.cluster031.hosting.ovh.net
```

Naviguer vers le dossier:
```bash
cd /home/flyitta/www/internal/tools/helios/src/
```

Exécuter l'analyse:
```bash
php analyze_users_prod.php
```

Cette commande affiche:
- Liste des utilisateurs fly-it.tech à supprimer
- Liste des utilisateurs à garder
- Relations existantes (CRA, documents, payslips)
- Résumé des actions à effectuer

## ⚠️ ÉTAPE 3: Exécution en mode DRY RUN

Avant d'appliquer les modifications, faire un DRY RUN:

1. Ouvrir le fichier `cleanup_users_prod.php` dans WinSCP
2. Vérifier que `$DRY_RUN = false;` est bien à `true` pour le premier test
3. Sauvegarder

Exécuter en SSH:
```bash
php cleanup_users_prod.php
```

Cette commande simule les modifications SANS les appliquer.

## ✅ ÉTAPE 4: Exécution RÉELLE

**⚠️ ATTENTION: Cette étape est irréversible !**

Avant de continuer, vérifier que:
- [ ] Le DRY RUN s'est bien passé
- [ ] Les utilisateurs à supprimer sont corrects
- [ ] Les pays à modifier sont corrects
- [ ] Tarik admin est bien conservé

Si tout est OK:

1. Ouvrir le fichier `cleanup_users_prod.php` dans WinSCP
2. Modifier `$DRY_RUN = true;` en `$DRY_RUN = false;`
3. Sauvegarder

Exécuter en SSH:
```bash
php cleanup_users_prod.php
```

Quand le script demande confirmation, taper: `yes`

## 📊 ÉTAPE 5: Vérification post-exécution

Vérifier l'état final de la base:
```bash
php analyze_users_prod.php
```

Vérifier que:
- [ ] Tous les users fly-it.tech (sauf Tarik) ont été supprimés
- [ ] Les alternants (Anis, Rayan, Gabriella) sont en France
- [ ] Tous les autres consultants sont en Suisse
- [ ] Tarik admin est toujours présent

## 🧪 ÉTAPE 6: Tests du module Documents

Se connecter à l'interface web de prod:
- URL: https://internal.fly-it.tech/tools/helios/ (ou l'URL de votre prod)
- Email: tarik.gilani@fly-it.tech
- Password: Anais2016##

Tester pour plusieurs utilisateurs:

### 1. Test Baptiste AUBERT (ID 2)
```bash
# En SSH, vérifier les documents de Baptiste
cd /home/flyitta/www/internal/tools/helios/
ls -la uploads/documents/2/
```

Dans l'interface web:
- Aller sur "Utilisateurs"
- Sélectionner Baptiste AUBERT
- Vérifier que ses documents s'affichent
- Essayer de visualiser un document
- Vérifier que les CRA sont bien liés

### 2. Test Anis BELKASSEM (alternant)
- Vérifier qu'il est bien en France
- Vérifier ses documents
- Vérifier ses CRA

### 3. Test Gabriella PETHO (alternant)
- Vérifier qu'elle est bien en France
- Vérifier ses documents
- Vérifier ses CRA

### 4. Test d'un consultant Suisse
Choisir un consultant au hasard (ex: Thomas ARTIEL):
- Vérifier qu'il est bien en Suisse
- Vérifier ses documents
- Vérifier ses CRA

## 🧹 ÉTAPE 7: Nettoyage

Supprimer les scripts temporaires en prod:
```bash
rm /home/flyitta/www/internal/tools/helios/src/cleanup_users_prod.php
rm /home/flyitta/www/internal/tools/helios/src/analyze_users_prod.php
```

En localhost, supprimer aussi:
```bash
rm C:\Users\tarik\Desktop\Helios\src\cleanup_users_localhost.php
rm C:\Users\tarik\Desktop\Helios\src\analyze_users_prod.php
rm C:\Users\tarik\Desktop\Helios\src\remote_analyze_users.php
```

## 📝 Résumé des actions effectuées

✅ Supprimés:
- Tous les utilisateurs avec email @fly-it.tech (SAUF Tarik admin)
- Leurs documents
- Leurs fiches de paie
- Leurs CRA
- Leurs notifications

✅ Mis à jour:
- Tous les consultants → Pays: Suisse
- Alternants (Anis, Rayan, Gabriella) → Pays: France

✅ Conservé:
- Tarik GILANI (admin) - avec tous ses droits

## 🆘 En cas de problème

Si quelque chose se passe mal:

1. **Erreur de connexion MySQL:**
   - Vérifier que vous êtes bien connecté en SSH
   - Vérifier les credentials dans le script

2. **Users manquants:**
   - Vérifier la sauvegarde de la base avant l'exécution
   - Restaurer depuis la sauvegarde si nécessaire

3. **Documents non accessibles:**
   - Vérifier les chemins dans PathHelper
   - Vérifier les permissions des fichiers
   - Consulter les logs nginx/PHP

4. **Relations brisées (CRA/Documents):**
   - Cela ne devrait PAS arriver car le script supprime en cascade
   - Si problème, vérifier la console MySQL pour les erreurs de clés étrangères

## 📞 Contact

En cas de problème, contacter:
- Tarik GILANI: tarik.gilani@fly-it.tech
