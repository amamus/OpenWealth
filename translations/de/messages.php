<?php
declare(strict_types=1);

/**
 * German (de-DE) dictionary — M2 Task 1 strings.
 * Task 2 extends this dictionary rather than duplicating it.
 * All user-facing text lives in these external dictionaries, never in
 * Domain or Infrastructure classes.
 */
return [
    'error.404.title' => 'Seite nicht gefunden',
    'error.404.message' => 'Die angeforderte Seite existiert nicht oder wurde verschoben.',
    'error.500.title' => 'Ein Fehler ist aufgetreten',
    'error.500.message' => 'Die Anfrage konnte nicht verarbeitet werden. Bitte versuchen Sie es später erneut.',
    'error.generic.title' => 'Ein Fehler ist aufgetreten',
    'error.generic.message' => 'Die Anfrage konnte nicht verarbeitet werden.',
    'route.home.title' => 'OpenWealth – Private Finanzplanung',
    'route.home.heading' => 'Willkommen bei OpenWealth',
    'route.logout.confirmation' => 'Sie wurden abgemeldet. Ihre Sitzungsdaten wurden gelöscht.',
    // Client-facing rejection messages, keyed by their stable technical
    // codes (fix round 1, Important 8). Equivalent en-GB entries exist in
    // translations/en/messages.php; coverage is regression-pinned by
    // TranslatorTest::testEveryClientFacingErrorCodeHasEquivalentDeAndEnEntries.
    'csrf.token_missing' => 'Ihr Sitzungstoken fehlt. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'csrf.token_invalid' => 'Ihr Sitzungstoken ist ungültig. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'http.body_too_large' => 'Der Anfrageinhalt ist zu groß oder seine Größe kann nicht überprüft werden.',
    'http.json_depth_exceeded' => 'Die Anfrage ist zu tief verschachtelt.',
    'http.invalid_json' => 'Die Anfrage enthält ungültiges JSON.',
    'http.not_found' => 'Die angeforderte Seite wurde nicht gefunden.',
    'http.method_not_allowed' => 'Diese Methode ist für die angeforderte Seite nicht erlaubt.',
    'workload.invalid_calculation' => 'Die Berechnungseingabe ist ungültig.',
    'workload.too_many_scenarios' => 'Die Anfrage enthält zu viele Szenarien.',
    'workload.term_out_of_range' => 'Die Laufzeit liegt außerhalb des erlaubten Bereichs.',
    'workload.rate_out_of_range' => 'Der Zinssatz liegt außerhalb des erlaubten Bereichs.',
    'workload.amount_out_of_range' => 'Ein Betrag liegt außerhalb des erlaubten Bereichs.',
    'workload.invalid_date' => 'Ein Datum in der Anfrage ist ungültig.',
    'workload.too_many_items' => 'Die Anfrage enthält zu viele Positionen.',
    'workload.work_exceeded' => 'Die angefragte Berechnung überschreitet das erlaubte Arbeitsaufkommen.',
    'workload.rate_exceeded' => 'Zu viele Anfragen. Bitte versuchen Sie es später erneut.',
    'workload.capacity_exceeded' => 'Die Anfragekapazität ist erreicht. Bitte versuchen Sie es später erneut.',
    'workload.unclassified_route' => 'Die angefragte Route ist nicht klassifiziert. Bitte versuchen Sie es später erneut.',
    'session.cleanup_saturated' => 'Die Sitzungsaufräumarbeit ist ausgelastet. Bitte versuchen Sie es später erneut.',
    'session.post_start_failed' => 'Die Sitzung konnte nicht sicher initialisiert werden. Bitte versuchen Sie es später erneut.',
    'session.logout_failed' => 'Die Abmeldung konnte nicht sicher abgeschlossen werden. Bitte versuchen Sie es erneut.',
    'navigation.language' => 'Sprache',
    'navigation.language_switch' => 'Sprache wechseln',
    // Slice 3C1: semantic layout labels (skip link + primary navigation).
    'navigation.skip_to_content' => 'Zum Inhalt springen',
    'navigation.primary' => 'Hauptnavigation',
    'locale.de-DE' => 'Deutsch',
    'locale.en-GB' => 'Englisch',
    'validation.locale_invalid' => 'Bitte wählen Sie eine unterstützte Sprache.',
    'validation.working_state_invalid' => 'Der zwischengespeicherte Arbeitsstand ist ungültig. Bitte versuchen Sie es erneut.',
    // Slice 3A: fixed controller-phase working-state error codes
    // (working_state.<reason>); equivalent en-GB entries exist in
    // translations/en/messages.php and coverage is regression-pinned by
    // TranslatorTest::testEveryClientFacingErrorCodeHasEquivalentDeAndEnEntries.
    'working_state.invalid_snapshot' => 'Der gespeicherte Arbeitsstand ist ungültig. Bitte versuchen Sie es erneut.',
    'working_state.non_canonical_snapshot' => 'Der gespeicherte Arbeitsstand hat kein unterstütztes Format. Bitte versuchen Sie es erneut.',
    'working_state.snapshot_too_large' => 'Der gespeicherte Arbeitsstand ist zu groß. Bitte reduzieren Sie die eingegebenen Daten.',
    'working_state.revision_overflow' => 'Die Versionsgrenze des Arbeitsstands wurde erreicht. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'working_state.invalid_revision' => 'Die Version des Arbeitsstands ist ungültig. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'working_state.invalid_client_sequence' => 'Die Anfragereihenfolge ist ungültig. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'working_state.invalid_state' => 'Der Sitzungszustand ist ungültig. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'working_state.method_not_allowed' => 'Diese Methode ist für die Arbeitsstand-Ressource nicht erlaubt.',
    'working_state.admission_required' => 'Die Anfrage wurde nicht zugelassen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'working_state.invalid_mode' => 'Der gewählte Modus ist ungültig. Bitte versuchen Sie es erneut.',
    'working_state.invalid_locale' => 'Die Sprachauswahl ist ungültig. Bitte wählen Sie eine unterstützte Sprache.',
    'working_state.revision_conflict' => 'Der Arbeitsstand wurde durch eine andere Anfrage geändert. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'working_state.session_closed' => 'Die Sitzung wurde geschlossen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
    'working_state.close_failed' => 'Die Sitzung konnte nicht sicher gespeichert werden. Bitte versuchen Sie es später erneut.',
    'working_state.close_warning' => 'Das Speichern der Sitzung ist ungewiss ausgegangen. Bitte prüfen Sie Ihre Daten, bevor Sie es erneut versuchen.',
];
