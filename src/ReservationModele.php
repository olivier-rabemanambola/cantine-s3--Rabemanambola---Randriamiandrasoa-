<?php
namespace App;

use PDO;
use DateTime;

class ReservationModele
{
    public static function verifierR1(PDO $pdo, string $client, string $couverts, string $menu): ?string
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

    // Vrai si le texte est une vraie date au format AAAA-MM-JJ
    private static function dateValide(string $texte): bool
    {
        $d = DateTime::createFromFormat('!Y-m-d', $texte);
        return $d !== false && $d->format('Y-m-d') === $texte;
    }

    // Vrai si la date de fin n'est pas avant la date de début
    private static function finApresDebut(string $debut, string $fin): bool
    {
        return new DateTime($fin) >= new DateTime($debut);
    }

    // Nombre de jours, premier et dernier jour compris
    private static function dureeEnJours(string $debut, string $fin): int
    {
        $ecart = (int) (new DateTime($debut))->diff(new DateTime($fin))->format('%a');
        return $ecart + 1;
    }

    // R2 : retourne null si tout est correct, sinon le message d'erreur
    public static function verifierR2(string $debut, string $fin): ?string
    {
        $debut = trim($debut);
        $fin = trim($fin);

        if (!self::dateValide($debut) || !self::dateValide($fin)) {
            return 'R2 : les dates doivent être au format AAAA-MM-JJ et exister.';
        }

        if (!self::finApresDebut($debut, $fin)) {
            return 'R2 : la date de fin ne peut pas être avant la date de début.';
        }

        if (self::dureeEnJours($debut, $fin) > 5) {
            return 'R2 : la durée est de 5 jours au maximum.';
        }

        return null;
    }

    // R3 : le premier jour doit tomber au moins 2 jours après la date du jour
    public static function verifierR3(string $dateJour, string $dateDebut): ?string
    {
        $jour = new DateTime(trim($dateJour));
        $debut = new DateTime(trim($dateDebut));

        // Écart en jours (négatif si le début est avant la date du jour)
        $ecart = (int) $jour->diff($debut)->format('%r%a');

        if ($ecart < 2) {
            return 'R3 : la réservation doit commencer au moins 2 jours après la date du jour.';
        }

        return null;
    }

    // Total des couverts déjà réservés (réservations confirmées) un jour donné
    private static function couvertsReservesLe(PDO $pdo, string $jour): int
    {
        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(couverts), 0)
         FROM reservations
         WHERE statut = 'confirmee'
           AND date_debut <= ?
           AND date_fin >= ?"
        );
        $stmt->execute([$jour, $jour]);

        return (int) $stmt->fetchColumn();
    }

    // R4 : pour chaque jour de la période, déjà réservés + demandés <= 120
    public static function verifierR4(PDO $pdo, string $couverts, string $dateDebut, string $dateFin): ?string
    {
        $jour = new DateTime(trim($dateDebut));
        $fin = new DateTime(trim($dateFin));

        while ($jour <= $fin) {
            $texte = $jour->format('Y-m-d');

            if (self::couvertsReservesLe($pdo, $texte) + (int) $couverts > 120) {
                return "R4 : plus assez de places le $texte (maximum 120 couverts par jour).";
            }

            $jour->modify('+1 day');
        }

        return null;
    }

        public static function inserer(PDO $pdo, string $client, string $menu, int $couverts, string $debut, string $fin, string $dateJour, int $montant): void
    {
        $stmt = $pdo->prepare(
            "INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES (?, ?, ?, ?, ?, ?, 'confirmee', ?)"
        );
        $stmt->execute([$client, $menu, $couverts, $debut, $fin, $montant, $dateJour]);
    }

    public static function calculerMontant(int $prixCouvert, int $couverts, string $dateDebut, string $dateFin, string $dateJour): int
    {
        $jours = (int) (new DateTime($dateDebut))->diff(new DateTime($dateFin))->format('%a') + 1;
        $repas = $couverts * $jours;
        $ecart = (int) (new DateTime($dateJour))->diff(new DateTime($dateDebut))->format('%r%a');

        $montant = $repas * $prixCouvert;            
        if ($ecart >= 2 && $ecart <= 4) {
            $montant += intdiv($montant, 10);        
        }
        if ($repas >= 100) {
            $montant -= intdiv($montant, 10);        
        }

        return intdiv($montant + 99, 100) * 100;    
    }

    public static function annuler(PDO $pdo, int $id, string $dateJour): array
    {
        $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = ?');
        $stmt->execute([$id]);
        $reservation = $stmt->fetch();

        if ($reservation === false) {
            return ["R8 : la réservation n° $id n'existe pas.", 'erreur'];
        }

        if ($reservation['statut'] === 'annulee') {
            return ["R8 : la réservation n° $id est déjà annulée.", 'erreur'];
        }

        $ecart = (int) (new DateTime($dateJour))->diff(new DateTime($reservation['date_debut']))->format('%r%a');

        if ($ecart < 0) {
            return ["R8 : la réservation n° $id a déjà commencé, elle ne peut plus être annulée.", 'erreur'];
        }

        if ($ecart >= 7) {
            $pourcentage = 100;
        } elseif ($ecart >= 3) {
            $pourcentage = 50;
        } else {
            $pourcentage = 0;
        }

        $remboursement = intdiv((int) $reservation['montant'] * $pourcentage, 100);

        $maj = $pdo->prepare(
            "UPDATE reservations SET statut = 'annulee', date_annulation = ?, remboursement = ? WHERE id = ?"
        );
        $maj->execute([$dateJour, $remboursement, $id]);

        return ["Réservation n° $id annulée : remboursement de " . number_format($remboursement, 0, '', ' ') . " Ar ($pourcentage %).", 'succes'];
    }
}