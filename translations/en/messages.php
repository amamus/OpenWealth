<?php
declare(strict_types=1);

/**
 * English (en-GB) dictionary — M2 Task 1 strings.
 * Task 2 extends this dictionary rather than duplicating it.
 * All user-facing text lives in these external dictionaries, never in
 * Domain or Infrastructure classes.
 */
return [
    'error.404.title' => 'Page not found',
    'error.404.message' => 'The requested page does not exist or has been moved.',
    'error.500.title' => 'An error occurred',
    'error.500.message' => 'The request could not be processed. Please try again later.',
    'error.generic.title' => 'An error occurred',
    'error.generic.message' => 'The request could not be processed.',
    'route.home.title' => 'OpenWealth – Private financial planning',
    'route.home.heading' => 'Welcome to OpenWealth',
    'route.logout.confirmation' => 'You have been signed out. Your session data has been deleted.',
    // Client-facing rejection messages, keyed by their stable technical
    // codes (fix round 1, Important 8). Equivalent de-DE entries exist in
    // translations/de/messages.php; coverage is regression-pinned by
    // TranslatorTest::testEveryClientFacingErrorCodeHasEquivalentDeAndEnEntries.
    'csrf.token_missing' => 'Your session token is missing. Please reload the page and try again.',
    'csrf.token_invalid' => 'Your session token is invalid. Please reload the page and try again.',
    'http.body_too_large' => 'The request body is too large or its size cannot be verified.',
    'http.json_depth_exceeded' => 'The request is nested too deeply.',
    'http.invalid_json' => 'The request contains invalid JSON.',
    'http.not_found' => 'The requested page was not found.',
    'http.method_not_allowed' => 'This method is not allowed for the requested page.',
    'workload.invalid_calculation' => 'The calculation input is invalid.',
    'workload.too_many_scenarios' => 'The request contains too many scenarios.',
    'workload.term_out_of_range' => 'The term is outside the allowed range.',
    'workload.rate_out_of_range' => 'The rate is outside the allowed range.',
    'workload.amount_out_of_range' => 'An amount is outside the allowed range.',
    'workload.invalid_date' => 'A date in the request is invalid.',
    'workload.too_many_items' => 'The request contains too many items.',
    'workload.work_exceeded' => 'The requested calculation exceeds the allowed work bound.',
    'workload.rate_exceeded' => 'Too many requests. Please try again later.',
    'workload.capacity_exceeded' => 'Request capacity has been reached. Please try again later.',
    'workload.unclassified_route' => 'The requested route is not classified. Please try again later.',
    'session.cleanup_saturated' => 'Session cleanup capacity is saturated. Please try again later.',
    'session.post_start_failed' => 'Session startup could not be completed safely. Please try again later.',
    'session.logout_failed' => 'Logout could not be completed safely. Please try again.',
    'navigation.language' => 'Language',
    'navigation.language_switch' => 'Switch language',
    'locale.de-DE' => 'German',
    'locale.en-GB' => 'English',
    'validation.locale_invalid' => 'Please choose a supported language.',
    'validation.working_state_invalid' => 'The saved working state is invalid. Please try again.',
];
