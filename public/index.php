<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\ReservationModele;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});

Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();

    $client = trim($donnees['client'] ?? '');
    $menu = trim($donnees['menu'] ?? '');
    $couverts = trim($donnees['couverts'] ?? '');
    $debut = trim($donnees['date_debut'] ?? '');
    $fin = trim($donnees['date_fin'] ?? '');
    $dateJour = trim($donnees['date_jour'] ?? '');

    $erreur = ReservationModele::verifierR1($pdo, $client, $couverts, $menu)
        ?? ReservationModele::verifierR2($debut, $fin)
        ?? ReservationModele::verifierR3($dateJour, $debut)
        ?? ReservationModele::verifierR4($pdo, $couverts, $debut, $fin);

    if ($erreur === null) {
        $stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = ?');
        $stmt->execute([$menu]);
        $prixCouvert = (int) $stmt->fetchColumn();

        $montant = ReservationModele::calculerMontant($prixCouvert, (int) $couverts, $debut, $fin, $dateJour);
        ReservationModele::inserer($pdo, $client, $menu, (int) $couverts, $debut, $fin, $dateJour, $montant);
        $message = 'Réservation enregistrée. Montant : ' . number_format($montant, 0, '', ' ') . ' Ar.';
        $type = 'succes';
    } else {
        $message = $erreur;
        $type = 'erreur';
    }

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $donnees,
        'dateJour' => $dateJour,
    ]);
});

Flight::route('POST /annuler/@id', function ($id) {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();
    $dateJour = trim($donnees['date_jour'] ?? '');

    $message = 'Annulation à faire pour la réservation n° ' . (int) $id;
    $type = 'succes';

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => [],
        'dateJour' => $dateJour,
    ]);
});
// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

Flight::start();
