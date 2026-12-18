<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

Flight::set('flight.views.path', __DIR__ . '/../views');

function afficherMessage(string $message, String $type, array $saisie){
  $pdo = App\Database::connexion();
  Flight::render('accueil', [
    'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
    'menus'        => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
    'message'      => $message,
    'type'         => $type,
    'saisie'       => $saisie,
    'dateJour'     => $saisie['date_jour'] ?? '2026-03-02',
    ]);
  }
  function lireDate(string $texte){ 
    $d = DateTime::createFromFormat('!Y-m-d', $texte);
    if ($d === false || $d->format('Y-m-d') !== $texte) {
      return null;
      }
      return $d;
  }
  function ecartJours(DateTime $debut, DateTime $fin): int {
    return (int) $debut->diff($fin)->format('%r%a');
  }
  function verifierDisponibilite(PDO $pdo, DateTime $debut, DateTime $fin, int $couverts){
    $stmt = $pdo->prepare(
      'SELECT COALESCE(SUM(couverts), 0)
      FROM reservations
      WHERE statut = :statut
      AND date_debut <= :jour
      AND date_fin   >= :jour'
    );

    $jour = clone $debut;
    while ($jour <= $fin) {
      $jourTexte = $jour->format('Y-m-d');

      $stmt->execute([
        ':statut' => 'confirmee',
        ':jour'   => $jourTexte,
      ]);
      $dejaReserves = (int) $stmt->fetchColumn();

      if ($dejaReserves + $couverts > 120) {
          return $jourTexte;
      }

      $jour->modify('+1 day');
    }
    return null;
}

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

//R3 : premier jour date > date du jour +2
Flight::route('POST /reserver', function() {
 $pdo = Database::connexion();

    $donnees = Flight::request()->data->getData();

    $client     = trim((string) ($donnees['client']     ?? ''));
    $menu       = (string) ($donnees['menu']            ?? '');
    $couverts   = (int) ($donnees['couverts']           ?? 0);
    $texteDebut = (string) ($donnees['date_debut']      ?? '');
    $texteFin   = (string) ($donnees['date_fin']        ?? '');
    $texteJour  = (string) ($donnees['date_jour']       ?? '');

    $debut = lireDate($texteDebut);
    $fin   = lireDate($texteFin);
    $jour  = lireDate($texteJour);

    if ($debut === null || $fin === null || $jour === null) {
        return afficherMessage('Erreur - R3', 'erreur', $donnees);
    }

    // R3
    if (ecartJours($jour, $debut) < 2) {
        return afficherMessage('Erreur - R3', 'erreur', $donnees);
    }

    //R4
    $jourComplet = verifierDisponibilite($pdo, $debut, $fin, $couverts);
    if ($jourComplet !== null) {
        return afficherMessage("Erreur - R4", 'erreur', $donnees);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO reservations
            (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES
            (:client, :menu, :couverts, :date_debut, :date_fin, 0, :statut, :date_reservation)'
    );
    $stmt->execute([
        ':client'           => $client,
        ':menu'             => $menu,
        ':couverts'         => $couverts,
        ':date_debut'       => $debut->format('Y-m-d'),
        ':date_fin'         => $fin->format('Y-m-d'),
        ':statut'           => 'confirmee',
        ':date_reservation' => $jour->format('Y-m-d'),
    ]);

    return afficherMessage('Accepté', 'succes', []);
});

// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

Flight::start();
