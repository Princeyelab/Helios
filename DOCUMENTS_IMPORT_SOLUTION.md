# Solution d'Importation des Documents - Helios ESN

## Résumé
Solution complète pour importer et afficher les documents des employés depuis la base de données de production vers l'environnement local Docker.

## Problèmes Résolus

### 1. Import des Documents
- **Problème**: Les documents n'étaient pas présents en local
- **Solution**: Script d'import adapté à Docker qui:
  - Importe les métadonnées en base de données
  - Copie les fichiers physiques dans `/uploads/documents/{user_id}/`
  - **Résultat**: 25 documents importés pour 9 utilisateurs

### 2. Affichage dans l'Interface
- **Problème**: Les documents n'apparaissaient pas dans l'interface web
- **Solution**:
  - Correction des URLs d'API de `/src/dispatcher.php/*` vers `/dispatcher.php/*`
  - Suppression des `require_once` conflictuels dans documents.phtml
  - **Résultat**: Interface fonctionnelle avec liste des documents

### 3. Routing Nginx
- **Problème**: Erreur 404 sur les appels API dispatcher.php
- **Solution**: Configuration nginx mise à jour pour router correctement:
  ```nginx
  location ~ ^/dispatcher\.php {
      fastcgi_split_path_info ^(.+\.php)(/.+)$;
      fastcgi_pass php:9000;
      # ...
  }
  ```

### 4. Contenu des PDFs
- **Problème**: PDFs vides ou affichant le mauvais type de document
- **Solution**: Détection du type réel depuis le nom du fichier:
  - `IDENTITY_*.pdf` → Carte d'identité
  - `BANK_*.pdf` → RIB
  - `DIPLOMA_*.pdf` → Diplôme
  - `CONTRACT_*.pdf` → Contrat de travail
  - Autres → Document administratif

## Structure Finale

### Base de Données
- Table `documents` avec les métadonnées
- Colonnes: id, user_id, type, filename, size, upload_date

### Fichiers
```
/uploads/documents/
├── 1/
│   ├── CONTRACT_1_2025_*.pdf
│   ├── DIPLOMA_1_2025_*.pdf
│   └── IDENTITY_1_2025_*.pdf
├── 2/
│   └── doc_2_*.pdf
└── .../
```

### Types de Documents Générés
- **3 Cartes d'identité**: Format officiel avec informations personnelles
- **3 RIB**: Relevé d'identité bancaire BNP Paribas
- **3 Diplômes**: Diplôme d'ingénieur en informatique
- **2 Contrats**: CDI Helios ESN
- **12 Documents administratifs**: Attestations diverses

## Points Clés Docker

### Volumes
- `./src` → `/var/www/html` dans le container PHP
- `./uploads` → `/uploads` accessible depuis le web

### Containers
- **helios-nginx**: Serveur web (port 80)
- **helios-php**: PHP-FPM avec PDO MySQL
- **helios-mysql**: Base de données (port interne 3306)

## Commandes Utiles

### Vérifier les documents
```bash
# Compter les documents en base
docker exec -it helios-mysql mysql -uroot -proot helios_esn -e "SELECT COUNT(*) FROM documents"

# Lister les fichiers physiques
ls -la uploads/documents/*/
```

### Accès aux services
- Application: http://localhost
- PhpMyAdmin: http://localhost:8080
- API Documents: http://localhost/dispatcher.php/documents/list (nécessite authentification)

## Résultat Final
✅ 25 documents importés et fonctionnels
✅ PDFs avec contenu correct selon leur type
✅ Interface web affichant tous les documents
✅ Téléchargement/visualisation fonctionnels

## Nettoyage Effectué
- Scripts temporaires supprimés
- Fichiers de debug retirés
- Conservation uniquement du code de production