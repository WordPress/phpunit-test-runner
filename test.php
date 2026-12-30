<?php
/**
 * WordPress PHPUnit Test Runner: Test script
 *
 * This script executes the WordPress Core PHPUnit test suite within the
 * prepared environment.
 *
 * @link https://github.com/wordpress/phpunit-test-runner/ Original source repository
 *
 * @package WordPress
 */
require __DIR__ . '/functions.php';

/*
 * Check for the presence of required environment variables.
 *
 * This function should be defined in functions.php and should throw an
 * exception or exit if any required variables are missing.
 */
check_required_env();

/**
 * Ensure that all environment variables are present with default values.
 */
$runner_vars = setup_runner_env_vars();

// Uses the flavor (usually to test WordPress Multisite)
$wpt_flavor_ini = trim( getenv( 'WPT_FLAVOR' ) );
switch ( $wpt_flavor_ini ) {
	case 0:
		$wpt_flavor_txt = ''; // Simple WordPress
		break;
	case 1:
		$wpt_flavor_txt = ' -c tests/phpunit/multisite.xml'; // WordPress Multisite
		break;
	default:
		$wpt_flavor_txt = '';
		break;
}
unset( $wpt_flavor_ini );

// Uses the extra tests group (e.g., ajax, ms-files, external-http)
$wpt_extratests_ini = trim( getenv( 'WPT_EXTRATESTS' ) );
switch ( $wpt_extratests_ini ) {
	case 0:
		$wpt_extratests_txt = ''; // no extra tests
		break;
	case 1:
		$wpt_extratests_txt = ' --group ajax'; // ajax tests
		break;
	case 2:
		$wpt_extratests_txt = ' --group ms-files'; // ms-files tests
		break;
	case 3:
		$wpt_extratests_txt = ' --group external-http'; // external-http tests
		break;
	default:
		$wpt_extratests_txt = '';
		break;
}
unset( $wpt_extratests_ini );

// Extra arguments for the default PHPUnit command, for example to leave out a test that fails for a known reason.
$wpt_phpunit_args = trim( getenv( 'WPT_PHPUNIT_ARGS' ) );

/*
 * Construct the command used for running the PHPUnit tests.
 *
 * PHPUnit always lists the risky tests at the end of the run, but it only
 * lists the skipped and incomplete tests, with the reason for each, when it
 * runs with --verbose. junit.xml marks those tests without a reason, so this
 * output is the only place where a host can see why a test did not run, for
 * example because a PHP extension is missing. WordPress core's own PHPUnit
 * workflow runs with --verbose too.
 */
$wpt_phpunit_cmd = trim( getenv( 'WPT_PHPUNIT_CMD' ) );
if ( empty( $wpt_phpunit_cmd ) ) {
	$wpt_phpunit_cmd = 'cd ' . escapeshellarg( $runner_vars['WPT_TEST_DIR'] ) . ' && ' . $runner_vars['WPT_PHP_EXECUTABLE'] . ' ./vendor/phpunit/phpunit/phpunit --dont-report-useless-tests --verbose' . $wpt_flavor_txt . $wpt_extratests_txt;
	if ( '' !== $wpt_phpunit_args ) {
		$wpt_phpunit_cmd .= ' ' . $wpt_phpunit_args;
	}
} elseif ( '' !== $wpt_phpunit_args ) {
	log_message( 'WPT_PHPUNIT_ARGS is ignored because WPT_PHPUNIT_CMD replaces the whole PHPUnit command.' );
}

// If an SSH connection string is provided, prepend the SSH command to the PHPUnit execution command.
if ( ! empty( $runner_vars['WPT_SSH_CONNECT'] ) ) {
	/*
	 * prepare.php copies only the PHPUnit files to the remote server, so
	 * tests/qunit/fixtures/ does not exist there. Without this variable, a REST
	 * API schema test in core tries to write a fixture file to that directory
	 * and the run reports an error. The assertions of that test still run.
	 */
	$wpt_phpunit_cmd = 'export WP_TESTS_SKIP_REST_API_CLIENT_FIXTURE_WRITE=1; ' . $wpt_phpunit_cmd;

	$wpt_phpunit_cmd = 'ssh ' . $runner_vars['WPT_SSH_OPTIONS'] . ' ' . escapeshellarg( $runner_vars['WPT_SSH_CONNECT'] ) . ' ' . escapeshellarg( $wpt_phpunit_cmd );
}

// Execute the PHPUnit command.
perform_operations(
	array(
		$wpt_phpunit_cmd,
	)
);
