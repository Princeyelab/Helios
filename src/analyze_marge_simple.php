<?php
define('BYPASS_AUTH', true);
require_once __DIR__ . '/config/database.php';

$db = getDB();

echo "<pre style='font-family: monospace; font-size: 12px;'>";

// Test différentes formules
$formules = [];

// Formule 1: Assignés uniquement (salaire brut)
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
$formules[] = ['nom' => 'Assignés (salaire brut)', 'data' => $f1];

// Formule 2: CA assignés - Masse totale
$stmt = $db->query("
    SELECT
        SUM(CASE WHEN assignmentId IS NOT NULL AND assignmentId > 0 AND tjm > 0 THEN tjm * 22 ELSE 0 END) as ca,
        SUM(salary) as masse,
        SUM(CASE WHEN assignmentId IS NOT NULL AND assignmentId > 0 AND tjm > 0 THEN tjm * 22 ELSE 0 END) - SUM(salary) as marge,
        22 as nb
    FROM users
    WHERE status = 'active' AND archived = 0
");
$f2 = $stmt->fetch(PDO::FETCH_ASSOC);
$formules[] = ['nom' => 'CA assignés - Masse totale (22)', 'data' => $f2];

// Formule 3: Avec coût employeur 13.4%
$stmt = $db->query("
    SELECT
        COUNT(*) as nb,
        SUM(salary * 1.134) as masse,
        SUM(tjm * 22) as ca,
        SUM((tjm * 22) - (salary * 1.134)) as marge
    FROM users
    WHERE status = 'active' AND archived = 0
    AND assignmentId IS NOT NULL AND assignmentId > 0
    AND tjm > 0 AND salary > 0
");
$f3 = $stmt->fetch(PDO::FETCH_ASSOC);
$formules[] = ['nom' => 'Assignés (coût × 1.134)', 'data' => $f3];

// Formule 4: Avec coût employeur 42%
$stmt = $db->query("
    SELECT
        COUNT(*) as nb,
        SUM(salary * 1.42) as masse,
        SUM(tjm * 22) as ca,
        SUM((tjm * 22) - (salary * 1.42)) as marge
    FROM users
    WHERE status = 'active' AND archived = 0
    AND assignmentId IS NOT NULL AND assignmentId > 0
    AND tjm > 0 AND salary > 0
");
$f4 = $stmt->fetch(PDO::FETCH_ASSOC);
$formules[] = ['nom' => 'Assignés (coût × 1.42)', 'data' => $f4];

// Calculer le coefficient pour obtenir 35 342€
$ca = $f1['ca'];
$masse = $f1['masse'];
$marge_prod = 35342;
$coeff = ($ca - $marge_prod) / $masse;

// Formule 5: Avec coefficient calculé
$stmt = $db->prepare("
    SELECT
        COUNT(*) as nb,
        SUM(salary * ?) as masse,
        SUM(tjm * 22) as ca,
        SUM((tjm * 22) - (salary * ?)) as marge
    FROM users
    WHERE status = 'active' AND archived = 0
    AND assignmentId IS NOT NULL AND assignmentId > 0
    AND tjm > 0 AND salary > 0
");
$stmt->execute([$coeff, $coeff]);
$f5 = $stmt->fetch(PDO::FETCH_ASSOC);
$formules[] = ['nom' => sprintf('Assignés (coût × %.4f)', $coeff), 'data' => $f5];

echo "═══════════════════════════════════════════════════════════════\n";
echo "      INVESTIGATION MARGE - RÉSULTATS\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

echo "OBJECTIF PRODUCTION: 35 342€ (33%)\n\n";

foreach ($formules as $i => $formule) {
    $d = $formule['data'];
    $ecart = abs($d['marge'] - 35342);
    $taux = $d['ca'] > 0 ? ($d['marge'] / $d['ca']) * 100 : 0;

    echo sprintf(
        "Formule %d: %s\n",
        $i + 1,
        $formule['nom']
    );
    echo sprintf(
        "  → %d utilisateurs | Masse: %s€ | CA: %s€\n",
        $d['nb'],
        number_format($d['masse'], 0, ',', ' '),
        number_format($d['ca'], 2, ',', ' ')
    );
    echo sprintf(
        "  → Marge: %s€ (%.0f%%) | Écart: %s€ %s\n\n",
        number_format($d['marge'], 2, ',', ' '),
        $taux,
        number_format($ecart, 0, ',', ' '),
        $ecart < 100 ? '✅ MATCH!' : ($ecart < 10000 ? '⚠️' : '❌')
    );
}

echo "═══════════════════════════════════════════════════════════════\n\n";

echo "🔍 ANALYSE DU COEFFICIENT\n\n";
echo sprintf("Pour obtenir une marge de 35 342€:\n");
echo sprintf("  → CA des assignés: %s€\n", number_format($ca, 2, ',', ' '));
echo sprintf("  → Masse salariale des assignés: %s€\n", number_format($masse, 0, ',', ' '));
echo sprintf("  → Coefficient nécessaire: %.4f\n", $coeff);
echo sprintf("  → Taux de charges: %.2f%%\n\n", ($coeff - 1) * 100);

// Liste des utilisateurs assignés
echo "═══════════════════════════════════════════════════════════════\n\n";
echo "👥 UTILISATEURS ASSIGNÉS (16)\n\n";

$stmt = $db->query("
    SELECT first_name, last_name, salary, tjm,
           (tjm * 22) as ca,
           ((tjm * 22) - salary) as marge_brute,
           ((tjm * 22) - (salary * {$coeff})) as marge_ajustee
    FROM users
    WHERE status = 'active' AND archived = 0
    AND assignmentId IS NOT NULL AND assignmentId > 0
    AND tjm > 0 AND salary > 0
    ORDER BY marge_brute DESC
");

$total_brute = 0;
$total_ajustee = 0;

while ($u = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo sprintf(
        "%-25s | Sal: %6.0f€ | TJM: %6.0f€ | CA: %7.0f€ | Brute: %7.0f€ | Ajustée: %7.0f€\n",
        substr($u['first_name'] . ' ' . $u['last_name'], 0, 25),
        $u['salary'],
        $u['tjm'],
        $u['ca'],
        $u['marge_brute'],
        $u['marge_ajustee']
    );
    $total_brute += $u['marge_brute'];
    $total_ajustee += $u['marge_ajustee'];
}

echo "\n";
echo sprintf("TOTAL MARGE BRUTE:   %s€\n", number_format($total_brute, 0, ',', ' '));
echo sprintf("TOTAL MARGE AJUSTÉE: %s€ ✅\n", number_format($total_ajustee, 0, ',', ' '));

echo "\n</pre>";
