<?
namespace App;

use PDO;

class ReservationModele {
    public static function verificationR1(PDO $pdo, string $client, string $couverts, string $menu): ?string
    {
        $longueur = mb_strlen(trim($client));
        if ($longueur < 1 || $longueur > 40) {
            return 'R1 : le nom du client doit contenir de 1 à 40 caractères.';
        }

        $couverts = trim($couverts);
        if (!preg_match('/^[0-9]+$/', $couverts) || (int) $couverts < 1 || (int) $couverts > 50) {
            return 'R1 : le nombre de couverts doit être un entier de 1 à 50.';
        }

        // Menu : doit exister dans la table menus
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM menus WHERE code = ?');
        $stmt->execute([$menu]);
        if ((int) $stmt->fetchColumn() === 0) {
            return 'R1 : ce menu n\'existe pas.';
        }

        return null;
    }
}