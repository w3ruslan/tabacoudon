<?php
// Mise à jour unique (décembre 2026) : descriptions manquantes, nom de rubrique, fautes de frappe.
// Appelée par ensureSchema() ; ne s'exécute qu'une fois (repère dans la table settings),
// pour ne jamais écraser ensuite ce qui est modifié dans l'admin.
declare(strict_types=1);

function majDecembre2026(PDO $pdo): void {
    $cle = 'maj_2026_12';
    try {
        $deja = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE `key` = ?');
        $deja->execute([$cle]);
        if ((int)$deja->fetchColumn() > 0) return;

        $pdo->beginTransaction();
        // Clé primaire : si deux visites arrivent en même temps, la seconde échoue ici et ne fait rien
        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)')->execute([$cle, '1']);

        // « Tabac » contient des e-liquides goût tabac, pas du tabac
        $pdo->exec("UPDATE categories SET name = 'Saveurs tabac' WHERE id = 1 AND name = 'Tabac'");

        // Fautes de saisie dans les saveurs (vérifiées sur les photos / noms des produits)
        $s = $pdo->prepare('UPDATE products SET flavor = ? WHERE id = ? AND flavor = ?');
        $s->execute(['Fruit de la passion, Kiwi', 204, 'Fruit de la passion,Cerise']);
        $s->execute(['Cranberry, Mûre, Framboise', 198, 'Cranberry, Müre,Framboise']);
        $s->execute(['Ananas, Mangue, Fruit de la passion, Pastèque', 216, 'Ananas,Mangue,Fruit de la passion,Pasteque']);

        // Descriptions : seulement là où il n'y en a pas
        $jnr = [
            188 => 'au fruit du dragon',
            189 => 'à la cerise et aux baies',
            190 => 'à la grenade et à la myrtille glacée',
            191 => 'à la myrtille, à la framboise et à la cerise',
            192 => 'à la menthe fraîche',
            193 => 'aux agrumes et au fruit de la passion',
            194 => 'à la fraise et à la myrtille glacée',
            195 => "à la pêche, à la mangue et à l'ananas",
            196 => 'à la fraise et à la framboise glacée',
            197 => 'à la fraise glacée',
            198 => 'à la cranberry, à la mûre et à la framboise',
            199 => 'à la fraise et au kiwi',
            200 => 'à la fraise et à la pastèque, avec une note glacée',
            201 => 'à la pastèque et au bubble gum',
            202 => 'à la mangue et au fruit de la passion',
            203 => 'à la pastèque, à la mangue et à la pêche',
            204 => 'au fruit de la passion et au kiwi',
            205 => 'à la pêche et aux fruits rouges',
            206 => 'à la cerise et à la pastèque glacée',
            207 => 'à la pomme et à la pêche',
            208 => 'à la mûre et à la framboise',
            209 => 'à la cerise et à la myrtille',
            210 => 'à la myrtille et à la framboise',
            211 => 'à la myrtille et à la framboise',
            212 => 'à la cerise glacée',
            213 => 'à la cerise et au cola',
            214 => 'aux fruits rouges',
            215 => 'à la cerise et à la canneberge',
            216 => "à l'ananas, à la mangue, au fruit de la passion et à la pastèque",
            217 => 'à la pêche glacée',
            218 => 'à la pastèque glacée',
            219 => 'à la pastèque et au litchi',
            287 => 'à la myrtille et à la framboise, avec une note fraîche',
            288 => 'à la myrtille, à la cerise et à la canneberge, avec une note fraîche',
            289 => 'aux fruits rouges glacés',
            297 => 'à la fraise et à la framboise glacée',
        ];
        $d = $pdo->prepare("UPDATE products SET description = ? WHERE id = ? AND (description IS NULL OR TRIM(description) = '')");
        foreach ($jnr as $id => $gout) {
            $d->execute(["E-liquide JNR $gout. Flacon de " . ($id === 297 ? '50' : '10') . ' ml.', $id]);
        }
        $d->execute(['E-liquide Airmust au cassis et à la mûre, avec une note fraîche. Format 200 ml.', 30]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // Ne jamais faire tomber le site pour ça.
    }
}
