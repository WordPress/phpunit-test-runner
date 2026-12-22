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
	$wpt_phpunit_cmd = 'ssh ' . $runner_vars['WPT_SSH_OPTIONS'] . ' ' . escapeshellarg( $runner_vars['WPT_SSH_CONNECT'] ) . ' ' . escapeshellarg( $wpt_phpunit_cmd );
}

/*
 * Execute the PHPUnit command.
 *
 * The result is checked after the plugin tests below, so a core failure does
 * not stop the plugins from being tested. The run still fails when core fails.
 */
log_message( $wpt_phpunit_cmd );
passthru( $wpt_phpunit_cmd, $core_return_code );

/*
 * Run the tests of each plugin listed in WPT_TEST_PLUGINS.
 *
 * Each plugin runs its own PHPUnit setup, with WP_TESTS_DIR pointing to the
 * core test suite of the checkout, so it uses the same wp-tests-config.php
 * and database. The results are written next to the core junit.xml. They are
 * not reported yet, and a failing plugin does not fail the run.
 */
foreach ( $runner_vars['WPT_TEST_PLUGINS'] as $plugin ) {
	// prepare.php removes a plugin it could not prepare, and the prepare directory is the source of the remote copy.
	if ( ! is_dir( $runner_vars['WPT_PREPARE_DIR'] . '/' . wpt_runner_get_plugin_dir( $plugin ) ) ) {
		log_message( 'Skipping the tests of plugin ' . $plugin . ', because it was not prepared.' );
		continue;
	}

	$plugin_junit = $runner_vars['WPT_TEST_DIR'] . '/tests/phpunit/build/logs/junit-' . str_replace( '/', '--', $plugin ) . '.xml';
	$plugin_cmd   = 'cd ' . escapeshellarg( $runner_vars['WPT_TEST_DIR'] . '/' . wpt_runner_get_plugin_dir( $plugin ) )
		. ' && WP_TESTS_DIR=' . escapeshellarg( $runner_vars['WPT_TEST_DIR'] . '/tests/phpunit' )
		. ' ' . $runner_vars['WPT_PHP_EXECUTABLE'] . ' ./vendor/phpunit/phpunit/phpunit --log-junit ' . escapeshellarg( $plugin_junit );

	if ( ! empty( $runner_vars['WPT_SSH_CONNECT'] ) ) {
		$plugin_cmd = 'ssh ' . $runner_vars['WPT_SSH_OPTIONS'] . ' ' . escapeshellarg( $runner_vars['WPT_SSH_CONNECT'] ) . ' ' . escapeshellarg( $plugin_cmd );
	}

	log_message( 'Running the tests of plugin ' . $plugin );
	log_message( $plugin_cmd );
	passthru( $plugin_cmd, $plugin_return_code );

	if ( 0 === $plugin_return_code ) {
		log_message( 'Plugin ' . $plugin . ' tests passed. Results: ' . $plugin_junit );
	} else {
		log_message( 'Plugin ' . $plugin . ' tests failed with exit code ' . $plugin_return_code . '. Results: ' . $plugin_junit );
	}
}

if ( 0 !== $core_return_code ) {
	error_message( 'Failed to perform operation: ' . $wpt_phpunit_cmd . '.' );
}
