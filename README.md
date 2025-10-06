# Helios ESN - Plateforme de Gestion CRM

## 📋 Description

Helios ESN est une plateforme complète de gestion pour entreprises de services du numérique (ESN). Elle offre une interface moderne et intuitive pour gérer les consultants, les clients, les comptes-rendus d'activité, et bien plus.

## ✨ Fonctionnalités Principales

### 🏢 Gestion Administrative
- **Dashboard** : Vue d'ensemble avec KPIs en temps réel
- **Gestion des utilisateurs** : Création, modification, désactivation des comptes
- **Gestion des rôles** : Admin, Manager, Consultant, Salarié, Freelance
- **Gestion des clients** : Base de données clients complète

### 📊 Suivi d'Activité
- **CRA (Compte Rendu d'Activité)** : Saisie et validation des temps
- **Génération de factures** : Création automatique basée sur les CRA
- **Calcul automatique** : CA mensuel, taux d'occupation, heures travaillées

### 💰 Gestion des Primes
- **Prime d'assiduité** : Calcul automatique selon les absences
- **Prime de performance** : Attribution personnalisée
- **Prime exceptionnelle** : Gestion des bonus ponctuels

### 💬 Communication
- **Chat intégré** : Messagerie temps réel par canaux
- **Appels audio/vidéo** : Communication directe entre collaborateurs
- **Notifications** : Système de notifications en temps réel

### 📄 Gestion Documentaire
- **Fiches de paie** : Accès et téléchargement sécurisé
- **Documents administratifs** : Centralisation des documents
- **Génération PDF** : Export automatique des factures et documents

### 🔐 Sécurité
- **Authentification sécurisée** : Système de connexion avec hash de mot de passe
- **Récupération de mot de passe** : Par email avec token sécurisé
- **Gestion des sessions** : Contrôle d'accès par rôle

## 🚀 Installation

### Prérequis
- PHP 7.4 ou supérieur
- MySQL 5.7 ou supérieur
- Serveur web (Apache/Nginx)

### Configuration

1. **Cloner le repository**
```bash
git clone https://github.com/votre-repo/helios-esn.git
cd helios-esn
```

2. **Configurer la base de données**
```bash
# Créer la base de données
mysql -u root -p -e "CREATE DATABASE helios_esn"

# Importer le schéma
mysql -u root -p helios_esn < src/database/schema.sql
```

3. **Configurer l'environnement**
```bash
# Copier le fichier d'environnement
cp src/.env.example src/.env

# Éditer avec vos paramètres
nano src/.env
```

Configuration minimale dans `.env`:
```env
# Base de données
DB_HOST=localhost
DB_NAME=helios_esn
DB_USER=root
DB_PASS=votremotdepasse

# Email (optionnel pour récupération mot de passe)
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USERNAME=votre-email@gmail.com
SMTP_PASSWORD=mot-de-passe-application
```

4. **Configurer le serveur web**

Pour Apache, créer un VirtualHost:
```apache
<VirtualHost *:80>
    ServerName helios.local
    DocumentRoot /chemin/vers/helios-esn/src

    <Directory /chemin/vers/helios-esn/src>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

5. **Lancer l'application**
```bash
# Avec PHP built-in server (développement)
cd src
php -S localhost:8000
```

## 📱 Utilisation

### Connexion
- URL: `http://localhost:8000`
- Comptes de démo:
  - Admin: `admin@helios-esn.com`
  - Manager: `marie.dupont@helios-esn.com`
  - Consultant: `jean.martin@helios-esn.com`
  - Mot de passe par défaut: `Helios2024!`

### Premiers pas
1. Se connecter avec un compte admin
2. Créer les utilisateurs depuis "Gestion Utilisateurs"
3. Configurer les clients dans "Gestion Clients"
4. Les utilisateurs peuvent saisir leurs CRA
5. Valider les CRA et générer les factures

## 🛠 Architecture Technique

### Structure du Projet
```
helios-esn/
├── src/
│   ├── app/
│   │   ├── Core/           # Classes principales
│   │   ├── Modules/         # Modules fonctionnels
│   │   └── Services/        # Services (Email, PDF, etc.)
│   ├── database/
│   │   └── schema.sql       # Schéma complet BDD
│   ├── img/                 # Images et logos
│   ├── uploads/             # Fichiers uploadés
│   └── index.php            # Point d'entrée
└── README.md
```

### Technologies Utilisées
- **Backend**: PHP 7.4+ natif
- **Base de données**: MySQL/MariaDB
- **Frontend**: Bootstrap 5, Alpine.js
- **Icons**: Bootstrap Icons
- **Temps réel**: WebSocket (optionnel)

## 🔧 Maintenance

### Sauvegarde Base de Données
```bash
mysqldump -u root -p helios_esn > backup_$(date +%Y%m%d).sql
```

### Logs
Les logs sont stockés dans les logs système PHP.

### Mises à jour
Toujours effectuer une sauvegarde avant mise à jour.

## 📞 Support

Pour toute question ou problème:
- Email: support@helios-esn.com
- Documentation: `/docs`

## 📄 Licence

Propriété de Helios ESN. Tous droits réservés.

---

© 2024 Helios ESN - Développé avec ❤️