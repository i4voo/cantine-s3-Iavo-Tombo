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

Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();   // nom du champ => valeur
 
    $client = trim((string) ($donnees['client'] ?? ''));
    $menu = trim((string) ($donnees['menu'] ?? ''));
    $couvertsTexte = trim((string) ($donnees['couverts'] ?? ''));
    $dateDebut = trim((string) ($donnees['date_debut'] ?? ''));
    $dateFin = trim((string) ($donnees['date_fin'] ?? ''));
    $dateJour = trim((string) ($donnees['date_jour'] ?? ''));
 
    $saisie = [
        'client' => $client,
        'menu' => $menu,
        'couverts' => $couvertsTexte,
        'date_debut' => $dateDebut,
        'date_fin' => $dateFin,
    ];
 
/// Réaffiche la page avec un message
    $afficher = function (string $message, string $type, array $saisie) use ($pdo, $dateJour) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => $message,
            'type' => $type,
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
    };
 
/// R1 : nom du client de 1 à 40 caractères uniquement
    $longueurNom = mb_strlen($client);
    if ($longueurNom < 1 || $longueurNom > 40) {
        $afficher('Refuse - R1', 'erreur', $saisie);
        return;
    }
 
/// R1 : couverts = entier de 1 à 50 
    if (!ctype_digit($couvertsTexte)) {
        $afficher('Refuse - R1', 'erreur', $saisie);
        return;
    }
    $couverts = (int) $couvertsTexte;

    if ($couverts < 1 || $couverts > 50) {
        $afficher('Refuse - R1 ', 'erreur', $saisie);
        return;
    }
 
/// R1 : le menu doit exister dans la table menus
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM menus WHERE code = :code');
    $stmt->execute([':code' => $menu]);
    if ((int) $stmt->fetchColumn() === 0) {
        $afficher('Refuse - R1', 'erreur', $saisie);
        return;
    }


/// R2 : les deux dates sont au format AAAA-MM-JJ et existent vraiment
    $lireDate = function (string $texte) {
        $d = DateTime::createFromFormat('!Y-m-d', $texte);
        if ($d === false || $d->format('Y-m-d') !== $texte) {
            return null;  
        }
        return $d;
    };
    $debut = $lireDate($dateDebut);
    $fin = $lireDate($dateFin);
    if ($debut === null || $fin === null) {
        $afficher('Refuse -R2', 'erreur', $saisie);
        return;
    }
 
/// R2 : la date de fin pas avant la date de début
    if ($fin < $debut) {
        $afficher('Refuse -R2', 'erreur', $saisie);
        return;
    }
 
/// R2 : duree d'au plus 5 jours, premier et dernier jour compris
    $nbJours = (int) $debut->diff($fin)->format('%a') + 1;
    if ($nbJours > 5) {
        $afficher('Refuse -R2', 'erreur', $saisie);
        return;
    }

/// R7 : arrondissement 
    $montant = 0;
    $montant = intdiv($montant + 99, 100) * 100; 
 
/// Enregistrement 
    $stmt = $pdo->prepare(
        'INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES (:client, :menu, :couverts, :date_debut, :date_fin, :montant, \'confirmee\', :date_reservation)'
    );
        $stmt->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => $couverts,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin,
        ':montant' => $montant,
        ':date_reservation' => $dateJour,
    ]);
 
    $afficher('Accepte', 'succes', []);
});

Flight::route('POST /annuler/@id', function (string $id) {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData(); 
 
    $dateJour = trim((string) ($donnees['date_jour'] ?? ''));
 
/// R8 : Raffiche la page avec un message 
    $afficher = function (string $message, string $type) use ($pdo, $dateJour) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => $message,
            'type' => $type,
            'saisie' => [],
            'dateJour' => $dateJour,
        ]);
    };
 
/// R8 : La date du jour doit être une vraie date AAAA-MM-JJ
    $jour = DateTime::createFromFormat('!Y-m-d', $dateJour);
    if ($jour === false || $jour->format('Y-m-d') !== $dateJour) {
        $afficher('Refuse -R8', 'erreur');
        return;
    }
 
/// R8 : numéro inconnu
    $reservation = false;
    if (ctype_digit($id)) {
        $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
        $stmt->execute([':id' => (int) $id]);
        $reservation = $stmt->fetch(); 
    }
    if ($reservation === false) {
        $afficher('Refuse -R8', 'erreur');
        return;
    }
 
/// R8 : reservation annueler
    if ($reservation['statut'] === 'annulee') {
        $afficher('Refuse -R8', 'erreur');
        return;
    }
 
/// R8 : ecart en jours entre la date du jour et le premier jour (- si deja commence)
    $premierJour = new DateTime($reservation['date_debut']);
    $ecart = (int) $jour->diff($premierJour)->format('%r%a');
    if ($ecart < 0) {
        $afficher('Refuse -R8', 'erreur');
        return;
    }
 
/// R8 : pourcentage rembourse
    if ($ecart >= 7) {
        $pourcentage = 100;
    } elseif ($ecart >= 3) {
        $pourcentage = 50;
    } else {
        $pourcentage = 0;
    }
    $remboursement = intdiv((int) $reservation['montant'] * $pourcentage, 100);
 
/// R8 : annulation (changement de statut)
    $stmt = $pdo->prepare('UPDATE reservations SET statut = \'annulee\', date_annulation = :date_annulation, remboursement = :remboursement
    WHERE id = :id'
    );
    $stmt->execute([
        ':date_annulation' => $dateJour,
        ':remboursement' => $remboursement,
        ':id' => (int) $id,
    ]);
 
    $afficher('Accepte', 'succes');
});

Flight::start();
