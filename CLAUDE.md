# Règles de développement pour Claude - Projet Helios ESN

## 🔴 RÈGLE ABSOLUE : TESTS EXHAUSTIFS OBLIGATOIRES

### Pour CHAQUE module, CHAQUE feature, aussi petite soit-elle :

1. **Tests Frontend Complets**
   - Tester TOUTES les interactions utilisateur
   - Vérifier TOUS les cas d'erreur d'affichage
   - Tester la responsivité sur différentes résolutions
   - Valider les formulaires côté client
   - Vérifier les messages d'erreur et de succès
   - Tester les états de chargement (spinners, disabled buttons)
   - Vérifier la navigation et les redirections

2. **Tests Backend Exhaustifs**
   - Tester TOUTES les routes API avec différents paramètres
   - Vérifier TOUS les cas d'erreur possibles
   - Tester les validations de données
   - Vérifier les permissions et la sécurité
   - Tester les transactions de base de données
   - Valider les retours JSON
   - Tester les limites (taille des fichiers, longueur des champs)

3. **Tests d'Intégration Poussés**
   - Test de bout en bout (E2E) complet
   - Vérifier la persistance des données
   - Tester les workflows complets
   - Valider l'intégration avec les autres modules
   - Tester les cas limites et edge cases
   - Vérifier le comportement après rechargement de page
   - Tester avec différents rôles utilisateur

4. **Stabilisation et Pérennisation**
   - Corriger TOUS les bugs trouvés avant de continuer
   - Ajouter une gestion d'erreur robuste
   - Implémenter des fallbacks et valeurs par défaut
   - Documenter les dépendances
   - S'assurer de la compatibilité cross-browser
   - Optimiser les performances
   - Ajouter des logs pour le debugging

5. **Fiabilisation du Code**
   - Utiliser des chemins relatifs portables (PathHelper)
   - Éviter les dépendances en dur
   - Implémenter des try-catch appropriés
   - Valider TOUTES les entrées utilisateur
   - Utiliser des prepared statements pour la BDD
   - Ajouter des commentaires sur les parties critiques
   - Créer des fonctions réutilisables

### Processus de Test Obligatoire :

1. **Avant de déclarer une feature terminée :**
   - [ ] Créer un fichier de test dédié
   - [ ] Exécuter les tests et vérifier 100% de succès
   - [ ] Tester manuellement dans l'interface
   - [ ] Vérifier dans la base de données
   - [ ] Tester après redémarrage Docker
   - [ ] Nettoyer les fichiers de test

2. **En cas d'échec :**
   - NE JAMAIS ignorer un test qui échoue
   - Corriger immédiatement le problème
   - Re-tester jusqu'à 100% de succès
   - Documenter la correction

## IMPORTANT : Environnement Docker

**TOUJOURS UTILISER DOCKER pour le développement et les tests**
- **NE JAMAIS** utiliser PHP natif (php -S localhost:8000)
- **TOUJOURS** utiliser les containers Docker configurés :
  - Web : http://localhost (port 80 via nginx)
  - PhpMyAdmin : http://localhost:8080
  - MySQL : localhost:3307 (dans Docker)
  - WebSocket : ws://localhost:8081
- Le driver MySQL PDO est configuré dans le container PHP
- La base de données MySQL tourne dans son container dédié

## Architecture et structure

1. **Toujours respecter l'architecture MVC dans src/**
   - Controllers dans `src/Controllers/`
   - Models dans `src/Models/`
   - Views dans `src/Views/`
   - Pas de sous-dossiers supplémentaires (pas de `src/app/Controllers/`)

2. **Toujours utiliser le dispatcher**
   - Tous les appels API passent par `src/dispatcher.php`
   - Format des endpoints : `/api/{module}/{action}/{id?}`
   - Le dispatcher fait le lien entre le front et les contrôleurs

## Gestion du code

3. **Toujours supprimer les fichiers temporaires**
   - Supprimer les fichiers de test après exécution
   - Supprimer les scripts one-shot une fois exécutés
   - Ne pas laisser de fichiers .sql ou .php de test

4. **Toujours tester le CRUD complet**
   - Vérifier Create, Read, Update, Delete
   - Tester côté backend (contrôleur + modèle)
   - Tester côté frontend (appels API + affichage)
   - S'assurer que le front consomme bien les données du dispatcher

## Base de données

5. **TOUJOURS exécuter les modifications SQL via Docker**
   - **NE JAMAIS** exécuter de scripts SQL directement en PHP natif
   - **TOUJOURS** utiliser PhpMyAdmin (http://localhost:8080) ou le client MySQL dans Docker
   - Pour exécuter un script SQL :
     - Soit via PhpMyAdmin (Import)
     - Soit via : `docker exec -i helios-mysql mysql -uroot -p helios_esn < script.sql`
   - Supprimer les fichiers .sql temporaires après exécution

6. **Ne JAMAIS mettre de données en dur dans le code**
   - Pas de dummies, fake data, ou données de test
   - Toutes les données doivent venir de la BDD
   - Si données nécessaires, les insérer en BDD

7. **Toujours vérifier la cohérence BDD**
   - Vérifier que les tables existent
   - Vérifier les relations entre tables (foreign keys)
   - S'assurer que les colonnes correspondent aux besoins

8. **Toujours aligner les Models avec la BDD**
   - Les propriétés du Model doivent correspondre aux colonnes
   - Les méthodes doivent utiliser les vrais noms de colonnes
   - Pas de mapping manuel si les noms sont différents

## Bonnes pratiques

9. **Gestion des uploads**
   - Fichiers dans `/uploads/` à la racine (pas dans src)
   - Sous-dossiers par type : documents/, payslips/, avatars/, etc.

10. **Sécurité**
   - Vérifier les droits d'accès dans les contrôleurs
   - Valider les données côté serveur
   - Utiliser les prepared statements PDO

11. **Cohérence des réponses API**
    - Format standard : `{success: true/false, data/error: ...}`
    - Messages d'erreur explicites
    - Codes HTTP appropriés

## Accès SSH Production

- **Serveur** : ssh.cluster031.hosting.ovh.net
- **Utilisateur** : flyitta
- **Mot de passe** : HelloSwiss2025
- **Chemin du projet** : /home/flyitta/www/internal/tools/helios/src

## Compte utilisateur Helios

- **Email** : tarik.gilani@fly-it.tech
- **Mot de passe** : Anais2016##
- Toujours faire attention à bien distinguer les paths entre le localhost et la prod
- Toujours faire des tests complets, très complets, et lors d'un déploiement en prod, se connecter avec le script de déploiement ou avec winscp avec le mot de passe HelloSwiss2025 pour tout tester en SSH, de tester les APIs, la BDD et de faire tous les correctifs nécessaires pour atteindre 100%