#!/bin/bash

# Script de déploiement - Mise à jour TJMs unique
# Date: 2025-10-02

echo "╔══════════════════════════════════════════════════════════╗"
echo "║  DÉPLOIEMENT - Unification TJMs et correction salaires  ║"
echo "╚══════════════════════════════════════════════════════════╝"
echo ""

# Étape 1: Upload des fichiers modifiés
echo "═══ ÉTAPE 1: UPLOAD DES FICHIERS ═══"
echo ""

# Utiliser WinSCP pour uploader les fichiers
"C:\Program Files (x86)\WinSCP\WinSCP.com" /script="C:\Users\tarik\Desktop\Helios\deploy\winscp_upload_files.txt"

if [ $? -ne 0 ]; then
    echo "❌ Échec de l'upload des fichiers"
    exit 1
fi

echo "✓ Fichiers uploadés avec succès"
echo ""

# Étape 2: Exécuter la migration SQL
echo "═══ ÉTAPE 2: MIGRATION BASE DE DONNÉES ═══"
echo ""

"C:\Program Files (x86)\WinSCP\WinSCP.com" /script="C:\Users\tarik\Desktop\Helios\deploy\winscp_migrate_db.txt"

if [ $? -ne 0 ]; then
    echo "❌ Échec de la migration"
    exit 1
fi

echo "✓ Migration exécutée avec succès"
echo ""

# Étape 3: Vérification
echo "═══ ÉTAPE 3: VÉRIFICATION ═══"
echo ""

echo "✓ Déploiement terminé avec succès !"
echo ""
echo "À faire manuellement:"
echo "  1. Tester le module CRA: https://fly-it.tech/internal/tools/helios/#/cra"
echo "  2. Tester le module Users: https://fly-it.tech/internal/tools/helios/#/users"
echo "  3. Vérifier l'édition inline des clients et TJMs"
echo "  4. Vérifier l'affichage complet des salaires"
echo ""
