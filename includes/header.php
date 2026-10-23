<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Einsatztagebuch</title>
    <?php /* ?v=… sorgt dafür, dass Browser nach einem Update die neue CSS laden statt der zwischengespeicherten */ ?>
    <link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?: '1' ?>">
</head>
<body>
<div class="topbar">
    <div class="brand">
        <button class="hamburger" id="hamburgerBtn" aria-label="Menü öffnen">
            <span></span><span></span><span></span>
        </button>
        <a href="dashboard.php" style="color:inherit; text-decoration:none;">
            Einsatztagebuch<?php if (defined('ORG_NAME') && ORG_NAME !== ''): ?> – <?= htmlspecialchars(ORG_NAME) ?><?php endif; ?>
        </a>
    </div>
    <div class="user-info">
        <?php
        $hilfeAnker = [
            'dashboard.php' => 'dashboard',
            'tagebuch.php' => 'tagebuch',
            'tagebucheintraege.php' => 'tagebuch',
            'eintrag_bearbeiten.php' => 'tagebuch',
            'aufgaben.php' => 'aufgaben',
            'aufgabe_bearbeiten.php' => 'aufgaben',
            'aufgabe_aus_eintrag.php' => 'aufgaben',
            'einsaetze.php' => 'einsaetze',
            'einsatz_bearbeiten.php' => 'einsaetze',
            'datenuebergabe.php' => 'einsaetze',
            'fahrzeuge.php' => 'fahrzeuge',
            'fahrzeuge_verwalten.php' => 'fahrzeuge',
            'fahrzeug_bearbeiten.php' => 'fahrzeuge',
            'fahrzeug_eigenschaften.php' => 'fahrzeuge',
            'bereitstellungsraeume.php' => 'fahrzeuge',
            'einsatz_fahrzeug_bearbeiten.php' => 'fahrzeuge',
            'einsatz_bestand.php' => 'personal',
            'auswertungen.php' => 'auswertungen',
            'auswertung_export.php' => 'auswertungen',
            'auswertung_export_pdf.php' => 'auswertungen',
            'einsatzbericht.php' => 'bericht',
            'benutzer.php' => 'benutzer',
            'benutzer_bearbeiten.php' => 'benutzer',
            'einstellungen.php' => 'einstellungen',
            'flags_verwalten.php' => 'auswertungen',
            'sachgebiete_verwalten.php' => 'sachgebiete',
        ];
        $aktuelleSeite = basename($_SERVER['PHP_SELF']);
        $hilfeZiel = 'hilfe.php' . (isset($hilfeAnker[$aktuelleSeite]) ? '#' . $hilfeAnker[$aktuelleSeite] : '');
        ?>
        <a href="<?= htmlspecialchars($hilfeZiel) ?>" style="margin-right:14px;">Hilfe</a>
        <a href="profil.php" class="username-link"><?= htmlspecialchars($_SESSION['name'] ?? $_SESSION['benutzername'] ?? '') ?></a>
        <?php if (!empty($_SESSION['sachgebiete'])): ?>
            <span style="color:rgba(255,255,255,0.75); font-size:13px;">(<?= htmlspecialchars(implode(', ', $_SESSION['sachgebiete'])) ?>)</span>
        <?php endif; ?>
        <a href="logout.php">Logout</a>
    </div>
</div>
<div class="layout">
    <div class="sidebar" id="sidebar">
        <div class="nav-title">Navigation</div>
        <div class="nav-gruppe">
            <div style="display:flex; align-items:stretch;">
                <a href="dashboard.php" class="<?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>" style="flex:1;">Dashboard</a>
                <button type="button" id="dashboardNavToggle" aria-label="Untermenü ein-/ausklappen"
                        style="background:none; border:none; color:inherit; cursor:pointer; padding:0 14px; font-size:12px; opacity:0.8;">
                    ▸
                </button>
            </div>
            <div id="dashboardNavUnter" style="display:none;">
                <a href="#" onclick="window.open('infoscreen_tagebuch.php', 'infoscreenTagebuch', 'width=' + screen.width + ',height=' + screen.height); return false;" style="padding-left:32px;">🖥️ Infoscreen Tagebuch</a>
                <a href="#" onclick="window.open('infoscreen_aufgaben.php', 'infoscreenAufgaben', 'width=' + screen.width + ',height=' + screen.height); return false;" style="padding-left:32px;">🖥️ Infoscreen Aufgaben</a>
                <?php if (sachgebietBazVorhanden(getDB())): ?>
                <a href="#" onclick="window.open('infoscreen_aufgaben.php?sachgebiet=BAZ', 'infoscreenAufgabenBaz', 'width=' + screen.width + ',height=' + screen.height); return false;" style="padding-left:32px;">🖥️ Infoscreen BAZ</a>
                <?php endif; ?>
            </div>
        </div>
        <a href="tagebucheintraege.php" class="<?= basename($_SERVER['PHP_SELF']) === 'tagebucheintraege.php' ? 'active' : '' ?>">Tagebucheinträge</a>
        <a href="aufgaben.php" class="<?= basename($_SERVER['PHP_SELF']) === 'aufgaben.php' ? 'active' : '' ?>">Aufgaben</a>
        <?php
        $fahrzeugeSeiten = ['fahrzeuge.php', 'fahrzeuge_verwalten.php', 'fahrzeug_bearbeiten.php', 'bereitstellungsraeume.php'];
        $aufFahrzeugeSeite = in_array(basename($_SERVER['PHP_SELF']), $fahrzeugeSeiten, true);
        ?>
        <div class="nav-gruppe">
            <div style="display:flex; align-items:stretch;">
                <a href="fahrzeuge.php" class="<?= basename($_SERVER['PHP_SELF']) === 'fahrzeuge.php' ? 'active' : '' ?>" style="flex:1;">Fahrzeuge &amp; Einheiten</a>
                <button type="button" id="fahrzeugeNavToggle" aria-label="Untermenü ein-/ausklappen"
                        style="background:none; border:none; color:inherit; cursor:pointer; padding:0 14px; font-size:12px; opacity:0.8;">
                    <?= $aufFahrzeugeSeite ? '▾' : '▸' ?>
                </button>
            </div>
            <div id="fahrzeugeNavUnter" style="<?= $aufFahrzeugeSeite ? '' : 'display:none;' ?>">
                <a href="fahrzeuge_verwalten.php" class="<?= basename($_SERVER['PHP_SELF']) === 'fahrzeuge_verwalten.php' || basename($_SERVER['PHP_SELF']) === 'fahrzeug_bearbeiten.php' ? 'active' : '' ?>" style="padding-left:32px;">Einheiten verwalten</a>
                <a href="bereitstellungsraeume.php" class="<?= basename($_SERVER['PHP_SELF']) === 'bereitstellungsraeume.php' ? 'active' : '' ?>" style="padding-left:32px;">Bereitstellungsräume</a>
            </div>
        </div>
        <a href="einsaetze.php" class="<?= basename($_SERVER['PHP_SELF']) === 'einsaetze.php' ? 'active' : '' ?>">Einsätze</a>
        <a href="auswertungen.php" class="<?= basename($_SERVER['PHP_SELF']) === 'auswertungen.php' ? 'active' : '' ?>">Auswertung Flags</a>
        <?php
        // Management (am Ende des Menüs). Admin: Benutzer & Rollen, Einstellungen (mit Unterpunkten), Datenübergabe.
        // Chef des Stabes: Einstellungen (nur Fahrzeugeigenschaften und Sachgebiete) und Datenübergabe.
        $einstellungenSeiten = ['einstellungen.php', 'flags_verwalten.php', 'fahrzeug_eigenschaften.php', 'sachgebiete_verwalten.php'];
        $aufEinstellungenSeite = in_array(basename($_SERVER['PHP_SELF']), $einstellungenSeiten, true);
        $einstellungenZiel = isAdmin() ? 'einstellungen.php' : 'fahrzeug_eigenschaften.php';
        $managementSeiten = array_merge(['benutzer.php', 'benutzer_bearbeiten.php', 'datenuebergabe.php'], $einstellungenSeiten);
        $aufManagementSeite = in_array(basename($_SERVER['PHP_SELF']), $managementSeiten, true);
        ?>
        <?php if (darfDatenuebergabe() || darfFahrzeugeigenschaftenVerwalten()): ?>
        <div class="nav-gruppe">
            <button type="button" id="managementNavToggle" class="nav-gruppen-knopf" aria-label="Untermenü ein-/ausklappen">
                <span>Management</span>
                <span id="managementNavPfeil" style="font-size:12px; opacity:0.8;"><?= $aufManagementSeite ? '▾' : '▸' ?></span>
            </button>
            <div id="managementNavUnter" style="<?= $aufManagementSeite ? '' : 'display:none;' ?>">
                <?php if (isAdmin()): ?>
                <a href="benutzer.php" class="<?= basename($_SERVER['PHP_SELF']) === 'benutzer.php' || basename($_SERVER['PHP_SELF']) === 'benutzer_bearbeiten.php' ? 'active' : '' ?>" style="padding-left:32px;">Benutzer &amp; Rollen</a>
                <?php endif; ?>
                <?php if (darfFahrzeugeigenschaftenVerwalten()): ?>
                <div class="nav-gruppe">
                    <div style="display:flex; align-items:stretch;">
                        <a href="<?= $einstellungenZiel ?>" class="<?= isAdmin() && basename($_SERVER['PHP_SELF']) === 'einstellungen.php' ? 'active' : '' ?>" style="flex:1; padding-left:32px;">Einstellungen</a>
                        <button type="button" id="einstellungenNavToggle" aria-label="Untermenü ein-/ausklappen"
                                style="background:none; border:none; color:inherit; cursor:pointer; padding:0 14px; font-size:12px; opacity:0.8;">
                            <?= $aufEinstellungenSeite ? '▾' : '▸' ?>
                        </button>
                    </div>
                    <div id="einstellungenNavUnter" style="<?= $aufEinstellungenSeite ? '' : 'display:none;' ?>">
                        <a href="fahrzeug_eigenschaften.php" class="<?= basename($_SERVER['PHP_SELF']) === 'fahrzeug_eigenschaften.php' ? 'active' : '' ?>" style="padding-left:48px;">Fahrzeugeigenschaften</a>
                        <a href="sachgebiete_verwalten.php" class="<?= basename($_SERVER['PHP_SELF']) === 'sachgebiete_verwalten.php' ? 'active' : '' ?>" style="padding-left:48px;">Sachgebiete</a>
                        <?php if (isAdmin()): ?>
                        <a href="flags_verwalten.php" class="<?= basename($_SERVER['PHP_SELF']) === 'flags_verwalten.php' ? 'active' : '' ?>" style="padding-left:48px;">Flags verwalten</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php if (darfDatenuebergabe()): ?>
                <a href="datenuebergabe.php" class="<?= basename($_SERVER['PHP_SELF']) === 'datenuebergabe.php' ? 'active' : '' ?>" style="padding-left:32px;">Datenübergabe</a>
                <?php endif; ?>
                <?php /* Menüpunkt "Anmeldeprotokoll" bewusst ausgeblendet, bis geklärt ist,
                         ob das jemand sehen soll. Seite selbst bleibt admin-only unter
                         anmeldeprotokoll.php erreichbar, nur der Link fehlt hier. */ ?>
            </div>
        </div>
        <?php endif; ?>
        <div class="sidebar-impressum">
            published by Roland Zenz under
            <a href="https://interoperable-europe.ec.europa.eu/collection/eupl/eupl-text-eupl-12" target="_blank" rel="noopener">EUPL-1.2</a>
        </div>
    </div>
    <div class="content">
