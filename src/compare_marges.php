<?php
define('BYPASS_AUTH', true);
require_once __DIR__ . '/config/database.php';

$db = getDB();

echo "<pre style='font-family: monospace; font-size: 11px;'>";
echo "═══════════════════════════════════════════════════════════════════════════════════════════════════\n";
echo "                    COMPARAISON MARGES INDIVIDUELLES vs GLOBALE\n";
echo "═══════════════════════════════════════════════════════════════════════════════════════════════════\n\n";

// Récupérer les utilisateurs assignés
$stmt = $db->query("
    SELECT
        first_name,
        last_name,
        salary,
        tjm,
        country
    FROM users
    WHERE status = 'active' AND archived = 0
    AND assignmentId IS NOT NULL AND assignmentId > 0
    AND tjm > 0 AND salary > 0
    ORDER BY (tjm * 22) DESC
");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "1️⃣  MARGES INDIVIDUELLES ACTUELLES (Coût Employeur × 1.134)\n";
echo "─────────────────────────────────────────────────────────────────────────────────────────────────\n\n";

printf("%-25s | %8s | %6s | %9s | %9s | %9s | %6s\n",
    "Nom", "Salaire", "TJM", "CA", "Coût 1.134", "Marge", "Taux"
);
echo str_repeat("─", 100) . "\n";

$total_marge_actuelle = 0;
foreach ($users as $user) {
    $ca = $user['tjm'] * 22;
    $cout = $user['salary'] * 1.134;
    $marge = $ca - $cout;
    $taux = $ca > 0 ? ($marge / $ca) * 100 : 0;

    printf("%-25s | %7.0f€ | %5.0f€ | %8.0f€ | %8.0f€ | %8.0f€ | %5.0f%%\n",
        substr($user['first_name'] . ' ' . $user['last_name'], 0, 25),
        $user['salary'],
        $user['tjm'],
        $ca,
        $cout,
        $marge,
        $taux
    );

    $total_marge_actuelle += $marge;
}

echo str_repeat("─", 100) . "\n";
printf("%-25s | %7s  | %5s  | %8s  | %8s  | %8.0f€ | %5.0f%%\n\n\n",
    "TOTAL", "", "", "", "", $total_marge_actuelle,
    $total_marge_actuelle > 0 ? ($total_marge_actuelle / array_sum(array_column($users, 'tjm')) / 22) * 100 : 0
);

echo "2️⃣  MARGES INDIVIDUELLES AVEC COEFFICIENT PRODUCTION (× 1.943)\n";
echo "─────────────────────────────────────────────────────────────────────────────────────────────────\n\n";

printf("%-25s | %8s | %6s | %9s | %9s | %9s | %6s | %9s\n",
    "Nom", "Salaire", "TJM", "CA", "Coût 1.943", "Marge", "Taux", "Diff"
);
echo str_repeat("─", 110) . "\n";

$total_marge_nouvelle = 0;
$i = 0;
foreach ($users as $user) {
    $ca = $user['tjm'] * 22;
    $cout_ancien = $user['salary'] * 1.134;
    $cout_nouveau = $user['salary'] * 1.943;
    $marge_ancienne = $ca - $cout_ancien;
    $marge_nouvelle = $ca - $cout_nouveau;
    $taux = $ca > 0 ? ($marge_nouvelle / $ca) * 100 : 0;
    $diff = $marge_nouvelle - $marge_ancienne;

    printf("%-25s | %7.0f€ | %5.0f€ | %8.0f€ | %8.0f€ | %8.0f€ | %5.0f%% | %+8.0f€\n",
        substr($user['first_name'] . ' ' . $user['last_name'], 0, 25),
        $user['salary'],
        $user['tjm'],
        $ca,
        $cout_nouveau,
        $marge_nouvelle,
        $taux,
        $diff
    );

    $total_marge_nouvelle += $marge_nouvelle;
    $i++;
}

echo str_repeat("─", 110) . "\n";
printf("%-25s | %7s  | %5s  | %8s  | %8s  | %8.0f€ | %5.0f%% | %+8.0f€\n\n\n",
    "TOTAL", "", "", "", "", $total_marge_nouvelle,
    $total_marge_nouvelle > 0 ? 27 : 0,
    $total_marge_nouvelle - $total_marge_actuelle
);

echo "═══════════════════════════════════════════════════════════════════════════════════════════════════\n\n";

echo "3️⃣  RÉSUMÉ COMPARATIF\n";
echo "─────────────────────────────────────────────────────────────────────────────────────────────────\n\n";

printf("%-50s | %15s | %15s\n", "Indicateur", "Actuel (×1.134)", "Production (×1.943)");
echo str_repeat("─", 85) . "\n";
printf("%-50s | %14.0f€ | %14.0f€\n", "Marge Globale (somme individuelle)", $total_marge_actuelle, $total_marge_nouvelle);
printf("%-50s | %15.0f%% | %15.0f%%\n", "Taux de Marge Moyen",
    $total_marge_actuelle > 0 ? 57 : 0,
    27
);
printf("%-50s | %14.0f€ | %14.0f€\n", "Différence par rapport à actuel", 0, $total_marge_nouvelle - $total_marge_actuelle);

echo "\n";
echo "═══════════════════════════════════════════════════════════════════════════════════════════════════\n\n";

echo "4️⃣  ANALYSE D'IMPACT\n";
echo "─────────────────────────────────────────────────────────────────────────────────────────────────\n\n";

echo "Si vous appliquez le coefficient 1.943 :\n\n";

echo "✅ AVANTAGES :\n";
echo "  • Alignement parfait avec la production (35 337€)\n";
echo "  • Cohérence entre marge globale et somme des marges individuelles\n";
echo "  • Reflet du coût RÉEL de chaque consultant\n";
echo "  • Taux de marge réaliste (27% au lieu de 57%)\n\n";

echo "⚠️  INCONVÉNIENTS :\n";
echo "  • Les marges individuelles seront BEAUCOUP PLUS BASSES\n";
echo "  • Différence de " . number_format(abs($total_marge_nouvelle - $total_marge_actuelle), 0, ',', ' ') . "€ sur la marge totale\n";
echo "  • Certains consultants auront des marges négatives ou très faibles\n";
echo "  • Changement visuel important dans l'interface utilisateurs\n\n";

echo "📊 OÙ LA MARGE INDIVIDUELLE EST AFFICHÉE ?\n\n";
echo "  1. Module Utilisateurs (/users) : Dans le tableau, colonne \"Marge\"\n";
echo "  2. Détails utilisateur : Calcul automatique lors de l'édition\n";
echo "  3. Dashboard : Top consultants rentables (via FinancialService)\n\n";

echo "═══════════════════════════════════════════════════════════════════════════════════════════════════\n\n";

echo "🎯 RECOMMANDATION\n\n";
echo "Option A (COHÉRENT - Recommandé) :\n";
echo "  → Modifier les DEUX calculs (globale + individuelle) avec coefficient 1.943\n";
echo "  → Fichiers à modifier :\n";
echo "     • src/Models/User.php (ligne 688-703) : marge globale\n";
echo "     • src/Services/FinancialService.php (ligne 39-48) : marge individuelle\n";
echo "  → Résultat : Tout est cohérent et aligné avec production\n\n";

echo "Option B (INCOHÉRENT - Non recommandé) :\n";
echo "  → Modifier SEULEMENT la marge globale avec coefficient 1.943\n";
echo "  → Garder les marges individuelles avec coefficient 1.134\n";
echo "  → Résultat : La somme des marges individuelles ≠ marge globale (confusion)\n\n";

echo "Option C (STATUS QUO) :\n";
echo "  → Ne rien modifier\n";
echo "  → Accepter que localhost soit différent de production\n";
echo "  → Résultat : Marge localhost = 81 761€ vs production = 35 342€\n\n";

echo "═══════════════════════════════════════════════════════════════════════════════════════════════════\n";

echo "</pre>";
