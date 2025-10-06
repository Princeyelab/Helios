# 📋 Guide : Paramètres Société Helios

## 🎯 Où trouver les paramètres société ?

### 1️⃣ **Via le Menu Principal (Sidebar)**

Dans la barre latérale gauche, section **"Gestion"** (visible uniquement pour les administrateurs) :

```
Dashboard
├── Gestion (Admin)
│   ├── Utilisateurs
│   ├── Clients
│   ├── 🔧 Paramètres Société  ← CLIQUEZ ICI
│   └── 📄 Visualiseur Factures
└── Modules
    └── CRA / Timesheets
```

### 2️⃣ **Via le Module CRA**

Dans le module CRA, un bouton "⚙️ Paramètres" est disponible dans la barre d'actions en haut à droite.

---

## 🏦 Ce que vous pouvez modifier

### **Informations Société**
- ✅ Nom de la société
- ✅ Adresse complète
- ✅ Ville
- ✅ Pays
- ✅ Logo de l'entreprise (upload PNG/JPG)

### **Contact**
- ✅ Email de contact
- ✅ Téléphone
- ✅ N° IDE (Identifiant d'Entreprise Suisse)
- ✅ N° TVA
- ✅ N° Registre du Commerce (RC)

### **Informations Bancaires (RIB)**
- ✅ **Nom de la banque**
- ✅ **IBAN** (votre RIB)
- ✅ **BIC / SWIFT**

### **Paramètres Factures**
- ✅ Texte de pied de page personnalisé
- ✅ Mentions légales

---

## 🚀 Comment accéder aux paramètres

### Méthode 1 : Direct via URL
```
http://localhost/company-settings
```

### Méthode 2 : Via le menu
1. Connectez-vous en tant qu'administrateur
2. Dans le menu de gauche, section "Gestion"
3. Cliquez sur "⚙️ Paramètres Société"

### Méthode 3 : Depuis le module CRA
1. Allez dans le module CRA
2. Cliquez sur le bouton "⚙️ Paramètres" en haut à droite

---

## 💾 Sauvegarde des modifications

1. Modifiez les champs souhaités
2. Pour le logo : cliquez sur "Choisir un logo" et sélectionnez votre fichier
3. Cliquez sur "✓ Enregistrer les modifications"
4. Les changements sont immédiatement appliqués aux nouvelles factures

---

## ⚡ Impact des modifications

Les paramètres modifiés seront automatiquement utilisés pour :
- ✅ Toutes les nouvelles factures générées
- ✅ Les exports PDF
- ✅ Les documents officiels

**Note :** Les factures déjà générées ne sont pas modifiées rétroactivement.

---

## 🔒 Sécurité

- Seuls les **administrateurs** peuvent accéder aux paramètres société
- Les modifications sont tracées avec l'ID de l'utilisateur
- Les uploads de logo sont limités à 5MB et aux formats PNG/JPG

---

## 📱 Support

En cas de problème :
1. Vérifiez que vous êtes connecté en tant qu'admin
2. Videz le cache de votre navigateur
3. Vérifiez que les dossiers `/uploads/company/` ont les bonnes permissions

---

## 🎨 Aperçu de l'interface

L'interface utilise un design **glassmorphism** moderne avec :
- Cards transparentes avec effet de flou
- Formulaires organisés par sections
- Aperçu en temps réel du logo
- Notifications de succès/erreur
- Sauvegarde automatique