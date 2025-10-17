<?php
/**
 * Investigation approfondie du problème de marge
 */

define('BYPASS_AUTH', true);

require_once __DIR__ . '/config/database.php';

header('Content-Type: text/plain; charset=UTF-8');

try {
    $db = getDB();

    echo "═══════════════════════════════════════════════════════════════\n";
    echo "      INVESTIGATION MARGE GLOBALE - ANALYSE APPROFONDIE\n";
    echo "═══════════════════════════════════════════════════════════════\n\n";

    // 1. TOUS LES UTILISATEURS ACTIFS
    echo "1️⃣  TOUS LES UTILISATEURS ACTIFS (22)\n";
    echo "─────────────────────────────────────────────────────────────\n\n";

    $stmt = $db->query("
        SELECT
            id,
            first_name,
            last_name,
            salary,
            tjm,
            assignmentId,
            is_staff,
            CASE
                WHEN is_staff = 1 THEN 'STAFF'
                WHEN assignmentId IS NULL OR assignmentId = 0 THEN 'INTERCONTRAT'
                ELSE 'ASSIGNÉ'
            END as categorie,
            (tjm * 22) as ca_mensuel,
            ((tjm * 22) - salary) as marge_brute
        FROM users
        WHERE status = 'active' AND archived = 0
        ORDER BY categorie, last_name, first_name
    ");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalUsers = 0;
    $totalSalary = 0;
    $totalCA = 0;
    $totalMarge = 0;

    $byCategorie = [
        'STAFF' => ['count' => 0, 'salary' => 0, 'ca' => 0, 'marge' => 0],
        'INTERCONTRAT' => ['count' => 0, 'salary' => 0, 'ca' => 0, 'marge' => 0],
        'ASSIGNÉ' => ['count' => 0, 'salary' => 0, 'ca' => 0, 'marge' => 0]
    ];

    $currentCategorie = '';
    foreach ($users as $user) {
        if ($currentCategorie !== $user['categorie']) {
            if ($currentCategorie !== '') echo "\n";
            echo ">>> {$user['categorie']} <<<\n\n";
            $currentCategorie = $user['categorie'];
        }

        printf(
            "%-3d %-25s | Sal: %6.0f€ | TJM: %6.2f€ | Client: %-4s | CA: %7.0f€ | Marge: %7.0f€\n",
            $user['id'],
            substr($user['first_name'] . ' ' . $user['last_name'], 0, 25),
            $user['salary'],
            $user['tjm'],
            $user['assignmentId'] ?: 'NULL',
            $user['ca_mensuel'],
            $user['marge_brute']
        );

        $totalUsers++;
        $totalSalary += $user['salary'];
        $totalCA += $user['ca_mensuel'];
        $totalMarge += $user['marge_brute'];

        $cat = $user['categorie'];
        $byCategorie[$cat]['count']++;
        $byCategorie[$cat]['salary'] += $user['salary'];
        $byCategorie[$cat]['ca'] += $user['ca_mensuel'];
        $byCategorie[$cat]['marge'] += $user['marge_brute'];
    }

    echo "\n";
    echo "═══════════════════════════════════════════════════════════════\n\n";

    // 2. RÉSUMÉ PAR CATÉGORIE
    echo "2️⃣  RÉSUMÉ PAR CATÉGORIE\n";
    echo "─────────────────────────────────────────────────────────────\n\n";

    foreach ($byCategorie as $cat => $data) {
        echo sprintf(
            "%-15s | Nb: %2d | Masse Sal: %7.0f€ | CA: %9.0f€ | Marge: %9.0f€\n",
            $cat,
            $data['count'],
            $data['salary'],
            $data['ca'],
            $data['marge']
        );
    }

    echo "\n";
    printf("TOTAL           | Nb: %2d | Masse Sal: %7.0f€ | CA: %9.0f€ | Marge: %9.0f€\n",
        $totalUsers, $totalSalary, $totalCA, $totalMarge);

    echo "\n";
    echo "═══════════════════════════════════════════════════════════════\n\n";

    // 3. DIFFÉRENTES FORMULES DE CALCUL
    echo "3️⃣  TESTS DE DIFFÉRENTES FORMULES DE CALCUL\n";
    echo "─────────────────────────────────────────────────────────────\n\n";

    // Formule 1 : Marge des assignés uniquement (assignmentId > 0)
    $stmt = $db->query("
        SELECT
            COUNT(*) as nb,
            SUM(salary) as masse,
            SUM(tjm * 22) as ca,
            SUM((tjm * 22) - salary) as marge
        FROM users
        WHERE status = 'active' AND archived = 0
        AND assignmentId IS NOT NULL AND assignmentId > 0
        AND tjm > 0 AND salary > 0
    ");
    $f1 = $stmt->fetch(PDO::FETCH_ASSOC);

    echo "Formule 1: Marge des ASSIGNÉS uniquement (tjm > 0, salary > 0, assignmentId > 0)\n";
    printf("  → %d utilisateurs | Masse: %s€ | CA: %s€ | Marge: %s€ (%.0f%%)\n",
        $f1['nb'],
        number_format($f1['masse'], 0, ',', ' '),
        number_format($f1['ca'], 2, ',', ' '),
        number_format($f1['marge'], 2, ',', ' '),
        ($f1['ca'] > 0 ? ($f1['marge'] / $f1['ca']) * 100 : 0)
    );
    echo "  → Écart avec production (35 342€): " . number_format(abs($f1['marge'] - 35342), 0, ',', ' ') . "€\n\n";

    // Formule 2 : Marge de TOUS les utilisateurs (incluant staff et intercontrats)
    $stmt = $db->query("
        SELECT
            COUNT(*) as nb,
            SUM(salary) as masse,
            SUM(tjm * 22) as ca,
            SUM((tjm * 22) - salary) as marge
        FROM users
        WHERE status = 'active' AND archived = 0
    ");
    $f2 = $stmt->fetch(PDO::FETCH_ASSOC);

    echo "Formule 2: Marge de TOUS les utilisateurs (staff + intercontrats + assignés)\n";
    printf("  → %d utilisateurs | Masse: %s€ | CA: %s€ | Marge: %s€ (%.0f%%)\n",
        $f2['nb'],
        number_format($f2['masse'], 0, ',', ' '),
        number_format($f2['ca'], 2, ',', ' '),
        number_format($f2['marge'], 2, ',', ' '),
        ($f2['ca'] > 0 ? ($f2['marge'] / $f2['ca']) * 100 : 0)
    );
    echo "  → Écart avec production (35 342€): " . number_format(abs($f2['marge'] - 35342), 0, ',', ' ') . "€\n\n";

    // Formule 3 : Marge avec coût employeur 13.4%
    $stmt = $db->query("
        SELECT
            COUNT(*) as nb,
            SUM(salary * 1.134) as cout_employeur,
            SUM(tjm * 22) as ca,
            SUM((tjm * 22) - (salary * 1.134)) as marge
        FROM users
        WHERE status = 'active' AND archived = 0
        AND assignmentId IS NOT NULL AND assignmentId > 0
        AND tjm > 0 AND salary > 0
    ");
    $f3 = $stmt->fetch(PDO::FETCH_ASSOC);

    echo "Formule 3: Marge avec COÛT EMPLOYEUR (salary × 1.134) - assignés uniquement\n";
    printf("  → %d utilisateurs | Coût Empl: %s€ | CA: %s€ | Marge: %s€ (%.0f%%)\n",
        $f3['nb'],
        number_format($f3['cout_employeur'], 0, ',', ' '),
        number_format($f3['ca'], 2, ',', ' '),
        number_format($f3['marge'], 2, ',', ' '),
        ($f3['ca'] > 0 ? ($f3['marge'] / $f3['ca']) * 100 : 0)
    );
    echo "  → Écart avec production (35 342€): " . number_format(abs($f3['marge'] - 35342), 0, ',', ' ') . "€\n\n";

    // Formule 4 : Marge avec coût employeur 42%
    $stmt = $db->query("
        SELECT
            COUNT(*) as nb,
            SUM(salary * 1.42) as cout_employeur,
            SUM(tjm * 22) as ca,
            SUM((tjm * 22) - (salary * 1.42)) as marge
        FROM users
        WHERE status = 'active' AND archived = 0
        AND assignmentId IS NOT NULL AND assignmentId > 0
        AND tjm > 0 AND salary > 0
    ");
    $f4 = $stmt->fetch(PDO::FETCH_ASSOC);

    echo "Formule 4: Marge avec COÛT EMPLOYEUR (salary × 1.42) - assignés uniquement\n";
    printf("  → %d utilisateurs | Coût Empl: %s€ | CA: %s€ | Marge: %s€ (%.0f%%)\n",
        $f4['nb'],
        number_format($f4['cout_employeur'], 0, ',', ' '),
        number_format($f4['ca'], 2, ',', ' '),
        number_format($f4['marge'], 2, ',', ' '),
        ($f4['ca'] > 0 ? ($f4['marge'] / $f4['ca']) * 100 : 0)
    );
    echo "  → Écart avec production (35 342€): " . number_format(abs($f4['marge'] - 35342), 0, ',', ' ') . "€\n\n";

    // Formule 5 : CA - Masse salariale TOTALE (pas juste les assignés)
    $stmt = $db->query("
        SELECT
            SUM(CASE WHEN assignmentId IS NOT NULL AND assignmentId > 0 AND tjm > 0 THEN tjm * 22 ELSE 0 END) as ca,
            SUM(salary) as masse_totale,
            SUM(CASE WHEN assignmentId IS NOT NULL AND assignmentId > 0 AND tjm > 0 THEN tjm * 22 ELSE 0 END) - SUM(salary) as marge
        FROM users
        WHERE status = 'active' AND archived = 0
    ");
    $f5 = $stmt->fetch(PDO::FETCH_ASSOC);

    echo "Formule 5: CA des assignés - Masse salariale TOTALE (22 utilisateurs)\n";
    printf("  → CA assignés: %s€ | Masse TOTALE: %s€ | Marge: %s€ (%.0f%%)\n",
        number_format($f5['ca'], 2, ',', ' '),
        number_format($f5['masse_totale'], 0, ',', ' '),
        number_format($f5['marge'], 2, ',', ' '),
        ($f5['ca'] > 0 ? ($f5['marge'] / $f5['ca']) * 100 : 0)
    );
    echo "  → Écart avec production (35 342€): " . number_format(abs($f5['marge'] - 35342), 0, ',', ' ') . "€\n\n";

    // Formule 6 : CA - Masse × 1.27 (taux moyen)
    $stmt = $db->query("
        SELECT
            SUM(tjm * 22) as ca,
            SUM(salary * 1.27) as cout_ajuste,
            SUM((tjm * 22) - (salary * 1.27)) as marge
        FROM users
        WHERE status = 'active' AND archived = 0
        AND assignmentId IS NOT NULL AND assignmentId > 0
        AND tjm > 0 AND salary > 0
    ");
    $f6 = $stmt->fetch(PDO::FETCH_ASSOC);

    echo "Formule 6: Marge avec coefficient × 1.27 - assignés uniquement\n";
    printf("  → CA: %s€ | Coût ajusté: %s€ | Marge: %s€ (%.0f%%)\n",
        number_format($f6['ca'], 2, ',', ' '),
        number_format($f6['cout_ajuste'], 2, ',', ' '),
        number_format($f6['marge'], 2, ',', ' '),
        ($f6['ca'] > 0 ? ($f6['marge'] / $f6['ca']) * 100 : 0)
    );
    echo "  → Écart avec production (35 342€): " . number_format(abs($f6['marge'] - 35342), 0, ',', ' ') . "€\n\n";

    echo "═══════════════════════════════════════════════════════════════\n\n";

    // 4. RECHERCHE DU COEFFICIENT EXACT
    echo "4️⃣  RECHERCHE DU COEFFICIENT EXACT\n";
    echo "─────────────────────────────────────────────────────────────\n\n";

    // Si on veut une marge de 35 342€ avec un CA de 130 991€
    // CA - (masse × coeff) = 35 342
    // 130 991 - (49 230 × coeff) = 35 342
    // 49 230 × coeff = 130 991 - 35 342
    // coeff = 95 649 / 49 230

    $ca = $f1['ca'];
    $masse = $f1['masse'];
    $marge_prod = 35342;

    if ($masse > 0) {
        $coeff = ($ca - $marge_prod) / $masse;
        echo "Pour obtenir une marge de 35 342€ avec:\n";
        echo "  → CA: " . number_format($ca, 2, ',', ' ') . "€\n";
        echo "  → Masse salariale des assignés: " . number_format($masse, 0, ',', ' ') . "€\n";
        echo "  → Il faudrait un coefficient de: " . number_format($coeff, 4) . "\n\n";

        echo "Soit un taux de charges de: " . number_format(($coeff - 1) * 100, 2) . "%\n\n";

        // Test avec ce coefficient
        $stmt = $db->prepare("
            SELECT
                SUM(tjm * 22) as ca,
                SUM(salary * ?) as cout_ajuste,
                SUM((tjm * 22) - (salary * ?)) as marge
            FROM users
            WHERE status = 'active' AND archived = 0
            AND assignmentId IS NOT NULL AND assignmentId > 0
            AND tjm > 0 AND salary > 0
        ");
        $stmt->execute([$coeff, $coeff]);
        $test = $stmt->fetch(PDO::FETCH_ASSOC);

        echo "Test avec ce coefficient:\n";
        printf("  → CA: %s€ | Coût: %s€ | Marge: %s€ ✅\n",
            number_format($test['ca'], 2, ',', ' '),
            number_format($test['cout_ajuste'], 2, ',', ' '),
            number_format($test['marge'], 2, ',', ' ')
        );
    }

    echo "\n";
    echo "═══════════════════════════════════════════════════════════════\n\n";

    // 5. ANALYSE DES ÉCARTS
    echo "5️⃣  CLASSEMENT DES FORMULES PAR PROXIMITÉ\n";
    echo "─────────────────────────────────────────────────────────────\n\n";

    $formules = [
        ['nom' => 'Formule 1 (assignés, salaire brut)', 'marge' => $f1['marge']],
        ['nom' => 'Formule 2 (tous, salaire brut)', 'marge' => $f2['marge']],
        ['nom' => 'Formule 3 (assignés, coût × 1.134)', 'marge' => $f3['marge']],
        ['nom' => 'Formule 4 (assignés, coût × 1.42)', 'marge' => $f4['marge']],
        ['nom' => 'Formule 5 (CA assignés - masse totale)', 'marge' => $f5['marge']],
        ['nom' => 'Formule 6 (assignés, coût × 1.27)', 'marge' => $f6['marge']]
    ];

    // Trier par proximité avec 35 342€
    usort($formules, function($a, $b) {
        return abs($a['marge'] - 35342) - abs($b['marge'] - 35342);
    });

    echo "Objectif: 35 342€\n\n";
    foreach ($formules as $i => $f) {
        $ecart = abs($f['marge'] - 35342);
        $proximite = (1 - ($ecart / 35342)) * 100;
        printf(
            "%d. %-45s | %9s€ | Écart: %7s€ | Proximité: %.1f%%\n",
            $i + 1,
            $f['nom'],
            number_format($f['marge'], 0, ',', ' '),
            number_format($ecart, 0, ',', ' '),
            max(0, $proximite)
        );
    }

    echo "\n";
    echo "═══════════════════════════════════════════════════════════════\n\n";

    echo "🎯 CONCLUSION\n";
    echo "─────────────────────────────────────────────────────────────\n\n";
    echo "La formule la plus proche serait avec un coefficient de " . number_format($coeff ?? 0, 4) . "\n";
    echo "Ce qui correspondrait à un taux de charges de " . number_format((($coeff ?? 1) - 1) * 100, 2) . "%\n\n";

} catch (Exception $e) {
    echo "❌ ERREUR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
