<?php
/**
 * WordPress PHPUnity Test Runner: Report script
 *
 * This script is responsible for collecting details related to the testing
 * environment and the outcome of the test suite before reporting the data
 * through the configured Reporter API.
 *
 * The information gathered includes:
 * - SVN revision,
 * - Environment details.
 * - Test outcomes.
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
check_required_env( false );

/**
 * Ensure that optional environment variables are present with default values.
 */
$runner_vars = setup_runner_env_vars();

/*
 * Retrieve the SVN revision number from the repository's Git log.
 *
 * The SVN revision number is extracted from the retrieves the latest commit
 * message using a combination of grep and cut commands.
 */
log_message( 'Getting SVN Revision' );
$rev = exec( 'git --git-dir=' . escapeshellarg( $runner_vars['WPT_PREPARE_DIR'] ) . '/.git log -1 --pretty=%B | grep "git-svn-id:" | cut -d " " -f 2 | cut -d "@" -f 2' );

/*
 * Retrieve the SVN commit message from the repository's Git log.
 *
 * The `git log` command is used to fetch the commit message being tested, and
 * its first line of actual text is reported. A commit message can start with a
 * blank line (r63330, for example) or contain nothing but the git-svn-id line,
 * and the Reporter API rejects an empty message, so taking the first line as-is
 * would fail the whole upload. When no text is found, the revision label is used.
 */
log_message( 'Getting SVN message' );
$message       = '';
$message_lines = array();
exec( 'git --git-dir=' . escapeshellarg( $runner_vars['WPT_PREPARE_DIR'] ) . '/.git log -1 --pretty=%B', $message_lines );

foreach ( $message_lines as $message_line ) {
	$message_line = trim( $message_line );

	if ( '' === $message_line || 0 === strpos( $message_line, 'git-svn-id:' ) ) {
		continue;
	}

	$message = $message_line;
	break;
}

if ( '' === $message ) {
	$message = 'r' . $rev;
}

/**
 * Prepares the file path for copying the junit.xml results.
 * Logs a message indicating the start of the operation to copy junit.xml results.
 * Constructs the file path to the junit.xml file(s) located in the test directory,
 * making use of the WPT_TEST_DIR environment variable. The path is sanitized to be
 * safely used in shell commands.
 */
log_message( 'Copying junit.xml results' );
$junit_location = escapeshellarg( $runner_vars['WPT_TEST_DIR'] ) . '/tests/phpunit/build/logs/*';
/**
 * Modifies the junit.xml results file path for a remote location if an SSH connection is available.
 * If the WPT_SSH_CONNECT environment variable is not empty, indicating that an SSH connection
 * is configured, this snippet adapts the junit_location variable to include the necessary SSH
 * command and options for accessing the remote file system. It concatenates SSH options with the
 * remote path to ensure that the junit.xml results can be accessed or copied over SSH.
 */
if ( ! empty( $runner_vars['WPT_SSH_CONNECT'] ) ) {
	// Quote the remote path once, together with the host, as prepare.php does. Since rsync 3.2.4 the quotes
	// of an already quoted WPT_TEST_DIR reach the remote host as part of the path, so the copy fails.
	$junit_location = '-e "ssh ' . $runner_vars['WPT_SSH_OPTIONS'] . '" ' . escapeshellarg( $runner_vars['WPT_SSH_CONNECT'] . ':' . $runner_vars['WPT_TEST_DIR'] . '/tests/phpunit/build/logs/*' );
}

// Construct the rsync command for synchronizing the junit.xml file.
$rsync_options = '-r';

if ( $runner_vars['WPT_DEBUG'] ) {
	$rsync_options = $rsync_options . 'v';
}

// Copy the junit.xml file from the test directory to the prepare directory.
$junit_exec = 'rsync ' . $rsync_options . ' ' . $junit_location . ' ' . escapeshellarg( $runner_vars['WPT_PREPARE_DIR'] );
perform_operations(
	array(
		$junit_exec,
	)
);

// Process the junit.xml file.
log_message( 'Processing and uploading junit.xml' );
$junit_path = $runner_vars['WPT_PREPARE_DIR'] . '/junit.xml';
if ( ! file_exists( $junit_path ) ) {
	error_message( 'junit.xml was not found at ' . $junit_path . ', so there are no test results to report. Aborting instead of reporting an empty result as a success. See https://github.com/WordPress/phpunit-test-runner/issues/311.' );
}
if ( ! is_readable( $junit_path ) ) {
	error_message( 'junit.xml exists at ' . $junit_path . ' but is not readable. Fix the file permissions and run the report again. See https://github.com/WordPress/phpunit-test-runner/issues/311.' );
}
$xml     = file_get_contents( $junit_path );
$results = process_junit_xml( $xml );

/*
 * Retrieves environment details from a JSON file or generates them if not available.
 * Initializes the environment details string. If an 'env.json' file exists in the prepared
 * directory, its contents are read into the environment details string. If the file doesn't
 * exist but the prepared directory is the same as the test directory, the environment details
 * are generated by calling a function that retrieves these details, then encoded into JSON format.
 */
$env = '';
if ( file_exists( $runner_vars['WPT_PREPARE_DIR'] . '/env.json' ) ) {
	$env = file_get_contents( $runner_vars['WPT_PREPARE_DIR'] . '/env.json' );
} elseif ( $runner_vars['WPT_PREPARE_DIR'] === $runner_vars['WPT_TEST_DIR'] ) {
	$env = json_encode( get_env_details(), JSON_PRETTY_PRINT );
}

/*
 * Submit the test results to the configured Test Reporter API.
 *
 * When an API key is provided, the results will be submitted to the configured
 * Test Reporter API.
 *
 * Otherwise, the test results will be logged locally.
 */
if ( ! empty( $runner_vars['WPT_REPORT_API_KEY'] ) ) {

	// Upload the results and capture the HTTP status and response body
	list( $http_status, $response_body, $curl_error ) = upload_results( $results, $rev, $message, $env, $runner_vars['WPT_REPORT_API_KEY'] );

	// Decode the JSON response body
	$response = json_decode( $response_body, true );
	if ( 20 == substr( $http_status, 0, 2 ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual

		// Construct and log a success message with a link if provided in the response
		$message  = 'Results successfully uploaded';
		$message .= isset( $response['link'] ) ? ': ' . $response['link'] : '';
		log_message( $message );

	} else {

		// Construct and log an error message with additional details if provided in the response
		$message  = 'Error uploading results';
		$message .= isset( $response['message'] ) ? ': ' . $response['message'] : '';
		$message .= '' !== $curl_error ? ': ' . $curl_error : '';
		$message .= ' (HTTP status ' . (int) $http_status . ')';
		error_message( $message );

	}
} else {

	// Log the test results and environment details locally if no API key is provided
	log_message( '[+] TEST RESULTS' . "\n\n" . $results . "\n\n" );
	log_message( '[+] ENVIRONMENT' . "\n\n" . $env . "\n\n" );

}
