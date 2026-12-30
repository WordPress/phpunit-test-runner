<?php
/**
 * Confirms the presence of required environment variables.
 *
 * For the test runner to function correctly, a few requirements must be met:
 * - A database configuration must be provided using the documented environment
 *   variables.
 * - The preparation and test directories must be the same when running
 *   locally (not making use of an SSH connection).
 *
 * @param bool $check_db Optional. Whether to confirm `WPT_DB_*` environment
 *                       variables are present. Default true.
 *
 * @return void This function does not return a value but will halt execution
 *              if any required environment variable is missing.
 *
 * @uses getenv() to retrieve environment variable values.
 * @uses error_message() to display error messages for missing variables.
 * @uses log_message() to log a success message when all checks pass.
 */
function check_required_env( $check_db = true ) {

	$required = array(
		'WPT_PREPARE_DIR',
		'WPT_TEST_DIR',
		'WPT_DB_NAME',
		'WPT_DB_USER',
		'WPT_DB_PASSWORD',
		'WPT_DB_HOST',
	);
	foreach ( $required as $var ) {
		if ( ! $check_db && 0 === strpos( $var, 'WPT_DB_' ) ) {
			continue;
		}
		if ( false === getenv( $var ) ) {
			error_message( $var . ' must be set as an environment variable.' );
		}
	}

	if ( empty( getenv( 'WPT_SSH_CONNECT' ) )
		&& getenv( 'WPT_TEST_DIR' ) !== getenv( 'WPT_PREPARE_DIR' ) ) {
		error_message( 'WPT_TEST_DIR must be the same as WPT_PREPARE_DIR when running locally.' );
	}

	log_message( 'Environment variables pass checks.' );
}

/**
 * Parses environment variables used to configure the test runner.
 *
 * @return array[] {
 *      Test runner configuration options.
 *
 *      @type array ...$0 {
 *          An associative array of test runner configuration options.
 *
 *          @type string $WPT_TEST_DIR               Path to the directory where wordpress-develop is placed for testing
 *                                                   after being prepared. Default '/tmp/wp-test-runner'.
 *          @type string $WPT_PREPARE_DIR            Path to the temporary directory where wordpress-develop is cloned
 *                                                   and configured. Default '/tmp/wp-test-runner'.
 *          @type string $WPT_SSH_CONNECT            List of inner blocks. An array of arrays that
 *                                                   have the same structure as this one.
 *          @type string $WPT_SSH_OPTIONS            HTML from inside block comment delimiters.
 *          @type string $WPT_PHP_EXECUTABLE         List of string fragments and null markers where
 *                                                   inner blocks were found.
 *          @type string $WPT_RM_TEST_DIR_CMD        Command for removing the test directory.
 *          @type string $WPT_REPORT_API_KEY         API key for submitting test results.
 *          @type bool   $WPT_DEBUG_MODE             Whether debug mode is enabled.
 *      }
 *  }
 */
function setup_runner_env_vars() {
	$test_dir      = trim( getenv( 'WPT_TEST_DIR' ) );
	$prepare_dir   = trim( getenv( 'WPT_PREPARE_DIR' ) );
	$ssh_options   = trim( getenv( 'WPT_SSH_OPTIONS' ) );
	$php_exec      = trim( getenv( 'WPT_PHP_EXECUTABLE' ) );
	$rm_test_dir   = trim( getenv( 'WPT_RM_TEST_DIR_CMD' ) );
	$assets_source = strtolower( trim( getenv( 'WPT_ASSETS_SOURCE' ) ) );

	$runner_configuration = array(
		'WPT_TEST_DIR' => '' !== $test_dir ? $test_dir : '/tmp/wp-test-runner',
	);

	return array_merge(
		$runner_configuration,
		array(
			'WPT_PREPARE_DIR'     => '' !== $prepare_dir ? $prepare_dir : '/tmp/wp-test-runner',
			'WPT_SSH_CONNECT'     => trim( getenv( 'WPT_SSH_CONNECT' ) ),
			'WPT_SSH_OPTIONS'     => '' !== $ssh_options ? $ssh_options : '-o StrictHostKeyChecking=no',
			'WPT_PHP_EXECUTABLE'  => '' !== $php_exec ? $php_exec : 'php',
			'WPT_RM_TEST_DIR_CMD' => '' !== $rm_test_dir ? $rm_test_dir : 'rm -rf ' . escapeshellarg( $runner_configuration['WPT_TEST_DIR'] ),
			'WPT_REPORT_API_KEY'  => trim( getenv( 'WPT_REPORT_API_KEY' ) ),
			'WPT_DEBUG'           => (bool) getenv( 'WPT_DEBUG' ),
			'WPT_ASSETS_SOURCE'   => '' !== $assets_source ? $assets_source : 'npm',
		)
	);
}

/**
 * Executes a set of shell commands.
 *
 * Each command is logged before being executed.
 *
 * When a non-zero return code is encountered, the error message is displayed
 * and the runner will fail.
 *
 * @param array $operations A list of shell commands (strings) to execute.
 * Each command should be a valid shell command and properly escaped for safety.
 * The commands are executed in the order they appear in the array.
 *
 * @return void This function does not return a value. However, it will output
 * the result of each shell command to the standard output and log the
 * execution. It will also halt on the first command that fails, displaying an
 * error message.
 *
 * @uses log_message() to log each operation before execution. This can be used
 * for debugging or auditing purposes.
 *
 * @uses passthru() to execute the shell command, which provides direct output
 * to the browser. Be aware that using this function with untrusted input can
 * lead to security vulnerabilities, such as command injection attacks.
 *
 * @uses error_message() to display an error message if a shell command fails.
 * The execution stops at the first failure.
 */
function perform_operations( $operations ) {
	foreach ( $operations as $operation ) {
		log_message( $operation );
		passthru( $operation, $return_code );

		// Check for command execution failure.
		if ( 0 !== $return_code ) {
			error_message( 'Failed to perform operation: ' . $operation . '.' );
			return;
		}
	}
}

/**
 * Writes a message to the standard output (STDOUT).
 *
 * The message is appended with PHP_EOL to ensure proper line breaks on
 * different operating systems.
 *
 * @param string $message The message to be logged.
 *
 * @return void This function does not return a value. It directly writes the
 * message to STDOUT, which is typically visible in the console or terminal
 * where the PHP script is executed.
 *
 * @uses fwrite() to write the message to STDOUT. This is a low-level file
 * operation function that works with various file streams, including standard
 * output, standard error, and regular files.
 */
function log_message( $message ) {
	fwrite( STDOUT, $message . PHP_EOL );
}

/**
 * Displays an error message and terminates the test runner execution.
 *
 * The error message is prefixed with "Error: " and appended with PHP_EOL
 * before being written to the standard output (STDOUT).
 *
 * After outputting the error message, the script will be terminated with a
 * status code of 1.
 *
 * @param string $message The error message to be logged. This string will be
 * output as provided, but prefixed with "Error: " to indicate its nature,
 * followed by a system-specific newline character.
 *
 * @return void This function does not return a value. It directly writes the
 * error message to STDERR and then terminates the script execution using
 * `exit(1)`, indicating an error condition to the environment.
 *
 * @uses fwrite() to write the error message to STDERR. This function is used
 * for low-level writing to file streams or output streams, in this case,
 * STDERR, which is specifically for error reporting.
 */
function error_message( $message ) {
	fwrite( STDERR, 'Error: ' . $message . PHP_EOL );
	exit( 1 );
}

/**
 * Ensures a single trailing slash is present at the end of a given string.
 *
 * File system operations often expect a single trailing slash when referring
 * to directories or paths. This ensures that only one trailing slash is
 * present at the end of a given string.
 *
 * @param string $string The input string to which a trailing slash will be
 * added. This could be a file path, URL, or any other string that requires a
 * trailing slash for proper formatting or usage.
 *
 * @return string The modified string with a single trailing slash appended at
 * the end. If the input string already has one or more trailing slashes, they
 * will be trimmed to a single slash.
 *
 * @uses rtrim() to remove any existing trailing slashes from the input string
 * before appending a new trailing slash. This ensures that the result
 * consistently has exactly one trailing slash, regardless of the input string's
 * initial state.
 */
function trailingslashit( $str ) {
	return rtrim( $str, '/' ) . '/';
}

/**
 * Extracts test results from a JUnit XML string.
 *
 * This extracts the relevant information from the test results into a format
 * accepted and understood by the WordPress Test Reporter plugin.
 *
 * The data specifically extracted is:
 * - Total number of tests.
 * - Number of failures.
 * - Number of errors.
 * - Overall execution time.
 *
 * When the XML data is missing, empty, unparseable, or carries no usable
 * result counts, execution stops with an error instead of returning an
 * empty or hollow result, because such a result is either rejected much
 * later with a confusing error or displayed in a misleading way. See
 * issue #311.
 *
 * @param string $xml_string The JUnit XML data as a string. This should be
 * well-formed XML representing the results of test executions, typically
 * generated by testing frameworks compatible with JUnit reporting.
 *
 * @return string A JSON encoded string that represents a summary of the test
 * results, including overall metrics and detailed information about each failed
 * or errored test case. The JSON structure will include keys for 'tests',
 * 'failures', 'errors', 'time', and 'testsuites', where 'testsuites' is an
 * array of test suites that contains the failures or errors.
 *
 * @uses simplexml_load_string() to parse the JUnit XML data into an object for
 * easy access and manipulation of the XML elements.
 *
 * @uses xpath() to query specific elements within the XML structure,
 * particularly to find test suites with failures or errors.
 *
 * @uses json_encode() to convert the array structure containing the test
 * results into a JSON formatted string.
 */
function process_junit_xml( $xml_string ) {
	if ( empty( $xml_string ) ) {
		error_message( 'junit.xml is missing or empty, so there are no test results to report. Aborting instead of reporting an empty result as a success. See https://github.com/WordPress/phpunit-test-runner/issues/311.' );
	}

	$previous_libxml_setting = libxml_use_internal_errors( true );
	libxml_clear_errors();

	// A full run's junit.xml can pass 12 MB, which libxml 2.10 and older refuse
	// to parse from a string ("Huge input lookup") without LIBXML_PARSEHUGE.
	$xml = simplexml_load_string( $xml_string, 'SimpleXMLElement', LIBXML_PARSEHUGE );

	$errors = libxml_get_errors();
	libxml_clear_errors();
	libxml_use_internal_errors( $previous_libxml_setting );

	if ( false === $xml ) {
		$detail = '';
		if ( ! empty( $errors ) ) {
			$first  = $errors[0];
			$detail = ' First parser error: ' . trim( $first->message ) . ' at line ' . (int) $first->line . '.';
		}
		error_message( 'junit.xml could not be parsed as XML, so the test results are unreadable. Aborting instead of reporting an unreadable result as a success.' . $detail . ' See https://github.com/WordPress/phpunit-test-runner/issues/311.' );
	}

	$xml_string = null;

	// PHPUnit wraps everything in <testsuites>, but a root <testsuite>
	// element is also a legitimate JUnit shape from other producers.
	$project = 'testsuite' === $xml->getName() ? $xml : $xml->testsuite;
	$results = array();

	if (
		! isset( $project['tests'] ) || '' === (string) $project['tests'] ||
		! isset( $project['failures'] ) || '' === (string) $project['failures'] ||
		! isset( $project['errors'] ) || '' === (string) $project['errors']
	) {
		error_message( 'junit.xml parsed but contains no usable test result counts, so the test results are unusable. A result without failure and error counts would be displayed as a success. Aborting instead. See https://github.com/WordPress/phpunit-test-runner/issues/311.' );
	}

	$results = array(
		'tests'    => (string) $project['tests'],
		'failures' => (string) $project['failures'],
		'errors'   => (string) $project['errors'],
		'time'     => (string) $project['time'],
	);

	$results['testsuites'] = array();

	$testsuites = $xml->xpath( '//testsuite[ ( count( testcase ) > 0 ) and ( @errors > 0 or @failures > 0 ) ]' );
	foreach ( $testsuites as $testsuite ) {
		$result = array(
			'name'     => (string) $testsuite['name'],
			'tests'    => (string) $testsuite['tests'],
			'failures' => (string) $testsuite['failures'],
			'errors'   => (string) $testsuite['errors'],
		);

		if ( empty( $result['failures'] ) && empty( $result['errors'] ) ) {
			continue;
		}
		$failures = array();
		foreach ( $testsuite->testcase as $testcase ) {
			// Capture both failure and error children.
			foreach ( array( 'failure', 'error' ) as $key ) {
				if ( isset( $testcase->{$key} ) ) {
					$failures[ (string) $testcase['name'] ] = array(
						'name' => (string) $testcase['name'],
						$key   => (string) $testcase->{$key},
					);
				}
			}
		}
		if ( $failures ) {
			$results['testsuites'][ (string) $testsuite['name'] ]              = $result;
			$results['testsuites'][ (string) $testsuite['name'] ]['testcases'] = $failures;
		}
	}

	return json_encode( $results );
}

/**
 * Submits test results to a reporting API endpoint.
 *
 * This submits test results and related metadata to a site running the
 * WordPress Test Reporter plugin using cURL.
 *
 * Reports are always submitted to WordPress.org Unless the WPT_REPORT_URL
 * environment variable is set.
 *
 * @param string $results The test results in a processed format (e.g., JSON)
 * ready for submission to the reporting API.
 *
 * @param string $rev The SVN revision associated with the test results. This
 * often corresponds to a specific code commit or build identifier.
 *
 * @param string $message The SVN commit message associated with the revision,
 * providing context or notes about the changes.
 *
 * @param string $env The environment data in JSON format, detailing the
 * conditions under which the tests were run, such as operating system, PHP
 * version, etc.
 *
 * @param string $api_key The API key for authenticating with the reporting API,
 * ensuring secure and authorized access.
 *
 * @return array An array containing three elements: the HTTP status code of the
 * response (int), the body of the response (string) from the reporting API, and
 * the cURL error message (string, empty when the request reached the API).
 * This can be used to verify successful submission or to handle errors.
 *
 * @uses curl_init(), curl_setopt(), and curl_exec() to perform the HTTP POST
 * request to the reporting API.
 *
 * @uses json_encode() to encode the data payload as a JSON string for
 * submission.
 *
 * @uses base64_encode() to encode the API key for HTTP Basic Authentication in
 * the Authorization header.
 */
function upload_results( $results, $rev, $message, $env, $api_key ) {
	$wpt_report_url = getenv( 'WPT_REPORT_URL' );
	if ( ! $wpt_report_url ) {
		$wpt_report_url = 'https://make.wordpress.org/hosting/wp-json/wp-unit-test-api/v1/results';
	}
	$process      = curl_init( $wpt_report_url );
	$access_token = base64_encode( $api_key );
	$data         = array(
		'results' => $results,
		'commit'  => $rev,
		'message' => $message,
		'env'     => $env,
	);
	$data_string  = json_encode( $data );

	// Set CURL options.
	curl_setopt( $process, CURLOPT_TIMEOUT, 30 );
	curl_setopt( $process, CURLOPT_POST, 1 );
	curl_setopt( $process, CURLOPT_CUSTOMREQUEST, 'POST' );
	curl_setopt( $process, CURLOPT_USERAGENT, 'WordPress PHPUnit Test Runner' );
	curl_setopt( $process, CURLOPT_POSTFIELDS, $data_string );
	curl_setopt( $process, CURLOPT_RETURNTRANSFER, true );
	curl_setopt(
		$process,
		CURLOPT_HTTPHEADER,
		array(
			"Authorization: Basic $access_token",
			'Content-Type: application/json',
			'Content-Length: ' . strlen( $data_string ),
		)
	);

	$return      = curl_exec( $process );
	$status_code = curl_getinfo( $process, CURLINFO_HTTP_CODE );
	$curl_error  = curl_error( $process );
	curl_close( $process );

	return array( $status_code, $return, $curl_error );
}

/**
 * Parse a WordPress-style database host into mysqli connection pieces.
 *
 * @param string $host Database host string.
 *
 * @return array|false Parsed connection pieces, or false on invalid input.
 */
function wpt_runner_parse_db_host( $host ) {
	$host = (string) $host;
	$socket = null;
	$port = null;
	$is_ipv6 = false;

	if ( '' === $host ) {
		return false;
	}

	$socket_pos = strpos( $host, ':/' );
	if ( false !== $socket_pos ) {
		$socket = substr( $host, $socket_pos + 1 );
		$host = substr( $host, 0, $socket_pos );
	}

	if ( substr_count( $host, ':' ) > 1 ) {
		if ( 1 !== preg_match( '/^(?:\[(?P<host>[0-9a-fA-F:.]+)\](?::(?P<port>[0-9]+))?|(?P<host_unbracketed>[0-9a-fA-F:.]+))$/', $host, $matches ) ) {
			return false;
		}
		$parsed_host = ! empty( $matches['host'] ) ? $matches['host'] : ( isset( $matches['host_unbracketed'] ) ? $matches['host_unbracketed'] : '' );
		$is_ipv6 = true;
	} else {
		if ( 1 !== preg_match( '/^(?P<host>[^:]*)(?::(?P<port>[0-9]+))?$/', $host, $matches ) ) {
			return false;
		}
		$parsed_host = $matches['host'];
	}

	if ( '' === $parsed_host ) {
		return false;
	}

	if ( isset( $matches['port'] ) && '' !== $matches['port'] ) {
		$port = (int) $matches['port'];
	}

	return array(
		'host'    => $parsed_host,
		'port'    => $port,
		'socket'  => $socket,
		'is_ipv6' => $is_ipv6,
	);
}

/**
 * Reads the minimum PHP version that a WordPress checkout requires.
 *
 * The version file is loaded inside this function, so its variables stay
 * local. WordPress reads the requirements of a new version the same way in
 * update_core().
 *
 * @param string $version_file Path to wp-includes/version.php in the checkout.
 * @return string The required PHP version, or an empty string when the file
 *                cannot be read or does not set one.
 */
function wpt_runner_get_required_php_version( $version_file ) {
	if ( ! is_readable( $version_file ) ) {
		return '';
	}

	include $version_file;

	return isset( $required_php_version ) && is_string( $required_php_version ) ? $required_php_version : '';
}

// The report.php fallback runs without WordPress bootstrap, so $wpdb is unavailable.
// phpcs:disable WordPress.DB.RestrictedFunctions -- Direct mysqli is limited to database version reporting.
/**
 * Gets the database server version, if it can be detected safely.
 *
 * @param string $db_host     Database host.
 * @param string $db_user     Database user.
 * @param string $db_password Database password.
 * @param string $db_name     Database name.
 *
 * @return string Raw server version string, or an empty string.
 */
function wpt_runner_get_db_server_version( $db_host, $db_user, $db_password, $db_name ) {
	$db_host = trim( (string) $db_host );
	$db_user = trim( (string) $db_user );
	$db_password = (string) $db_password;
	$db_name = trim( (string) $db_name );

	if ( '' === $db_host ) {
		$db_host = 'localhost';
	}

	if ( '' === $db_user || '' === $db_name ) {
		return '';
	}

	if ( ! class_exists( 'mysqli' ) ) {
		return '';
	}

	$required_functions = array(
		'mysqli_close',
		'mysqli_fetch_row',
		'mysqli_free_result',
		'mysqli_init',
		'mysqli_options',
		'mysqli_query',
		'mysqli_real_connect',
	);

	foreach ( $required_functions as $function_name ) {
		if ( ! function_exists( $function_name ) ) {
			return '';
		}
	}

	$parsed_host = wpt_runner_parse_db_host( $db_host );
	if ( false === $parsed_host ) {
		return '';
	}
	$connect_host = $parsed_host['host'];
	// mysqlnd expects IPv6 hosts in brackets, matching WordPress core's connection handling.
	if ( $parsed_host['is_ipv6'] && extension_loaded( 'mysqlnd' ) ) {
		$connect_host = '[' . $connect_host . ']';
	}

	$mysqli = null;
	$mysqli_report_mode = null;

	try {
		if ( class_exists( 'mysqli_driver' ) ) {
			$mysqli_driver = new mysqli_driver();
			$mysqli_report_mode = $mysqli_driver->report_mode;
		}

		if ( function_exists( 'mysqli_report' ) ) {
			mysqli_report( MYSQLI_REPORT_OFF );
		}

		$mysqli = mysqli_init();
		if ( false === $mysqli ) {
			return '';
		}

		if ( defined( 'MYSQLI_OPT_CONNECT_TIMEOUT' ) ) {
			mysqli_options( $mysqli, MYSQLI_OPT_CONNECT_TIMEOUT, 5 );
		}

		if ( ! @mysqli_real_connect(
			$mysqli,
			$connect_host,
			$db_user,
			$db_password,
			$db_name,
			$parsed_host['port'],
			$parsed_host['socket']
		) ) {
			return '';
		}

		$result = @mysqli_query( $mysqli, 'SELECT VERSION()' );
		if ( ! is_object( $result ) ) {
			return '';
		}

		$row = mysqli_fetch_row( $result );
		mysqli_free_result( $result );

		if ( ! is_array( $row ) || ! isset( $row[0] ) || '' === (string) $row[0] ) {
			return '';
		}

		return (string) $row[0];
	} catch ( Throwable $e ) {
		return '';
	} finally {
		if ( $mysqli instanceof mysqli ) {
			@mysqli_close( $mysqli );
		}
		if ( null !== $mysqli_report_mode && function_exists( 'mysqli_report' ) ) {
			mysqli_report( $mysqli_report_mode );
		}
	}
}

// phpcs:enable WordPress.DB.RestrictedFunctions

/**
 * Reads the Subversion revision of a wordpress-develop checkout from its last commit message.
 *
 * The git mirror of wordpress-develop ends every commit message with a line such as
 * `git-svn-id: https://develop.svn.wordpress.org/trunk@64232 ...`, also in a shallow clone.
 *
 * @param string $checkout_dir Path to the wordpress-develop checkout.
 * @return array|null Array with 'path' (trunk or branches/x.y) and 'revision' (int), or null when unknown.
 */
function wpt_runner_get_checkout_revision( $checkout_dir ) {
	$output = array();
	$retval = 0;
	exec( 'git -C ' . escapeshellarg( $checkout_dir ) . ' log -1 --format=%B 2>/dev/null', $output, $retval );

	if ( 0 !== $retval ) {
		return null;
	}

	if ( ! preg_match( '#git-svn-id: https://develop\.svn\.wordpress\.org/(trunk|branches/[0-9.]+)@([0-9]+)#', implode( "\n", $output ), $matches ) ) {
		return null;
	}

	return array(
		'path'     => $matches[1],
		'revision' => (int) $matches[2],
	);
}

/**
 * Finds the commit of the WordPress/WordPress built mirror that was built from a develop revision.
 *
 * Every mirror commit message carries a line such as `Built from https://develop.svn.wordpress.org/trunk@64232`.
 * Trunk is mirrored on `master`, a branch such as `branches/7.1` on `7.1-branch`. The lookup reads the latest
 * 100 commits of that mirror branch through the GitHub API, unauthenticated.
 *
 * @param string $svn_path Subversion path of the checkout: `trunk` or `branches/x.y`.
 * @param int    $revision Subversion revision of the checkout.
 * @return string|null Commit SHA on the mirror, or null when no commit for that revision is among the latest 100.
 */
function wpt_runner_find_mirror_commit( $svn_path, $revision ) {
	$ref = 'trunk' === $svn_path ? 'master' : substr( $svn_path, strlen( 'branches/' ) ) . '-branch';
	$url = 'https://api.github.com/repos/WordPress/WordPress/commits?sha=' . rawurlencode( $ref ) . '&per_page=100';

	$process = curl_init( $url );
	curl_setopt_array(
		$process,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 30,
			CURLOPT_HTTPHEADER     => array(
				'Accept: application/vnd.github+json',
				'User-Agent: WordPress-phpunit-test-runner',
			),
		)
	);
	$body   = curl_exec( $process );
	$status = (int) curl_getinfo( $process, CURLINFO_HTTP_CODE );

	if ( ! is_string( $body ) || 200 !== $status ) {
		$error = curl_error( $process );
		log_message( 'Built assets: the GitHub API answered ' . $status . ' for the mirror commit list' . ( '' !== $error ? ' (' . $error . ')' : '' ) . '.' );
		return null;
	}

	$commits = json_decode( $body, true );

	if ( ! is_array( $commits ) ) {
		return null;
	}

	$needle = '#' . preg_quote( 'Built from https://develop.svn.wordpress.org/' . $svn_path . '@' . $revision, '#' ) . '(?![0-9])#';

	foreach ( $commits as $commit ) {
		if ( ! isset( $commit['sha'], $commit['commit']['message'] ) ) {
			continue;
		}

		if ( preg_match( $needle, (string) $commit['commit']['message'] ) && preg_match( '/^[0-9a-f]{40}$/', (string) $commit['sha'] ) ) {
			return (string) $commit['sha'];
		}
	}

	return null;
}

/**
 * Installs the built files of a wordpress-develop checkout from the WordPress/WordPress mirror.
 *
 * The mirror is built from every develop revision, so its tree for the checked-out revision holds the same
 * generated files that `npm run build:dev` would write into `src/`: scripts, styles, the block assets, the
 * jQuery copies, the minified bundled-theme styles and so on. Only files that the checkout ignores are copied
 * (`git check-ignore`), so tracked files stay exactly as checked out. The caller runs the npm build when this
 * returns false; files copied before a failure are simply overwritten by that build.
 *
 * @param string $checkout_dir Path to the wordpress-develop checkout.
 * @param bool   $verbose      Whether to let wget and rsync print their progress.
 * @return bool Whether the files were installed and the sentinel files are in place.
 */
function wpt_runner_install_built_assets_from_mirror( $checkout_dir, $verbose = false ) {
	$revision = wpt_runner_get_checkout_revision( $checkout_dir );

	if ( null === $revision ) {
		log_message( 'Built assets: could not read the Subversion revision of the checkout.' );
		return false;
	}

	log_message( 'Built assets: the checkout is ' . $revision['path'] . '@' . $revision['revision'] . ', looking for its built mirror commit.' );

	$sha = wpt_runner_find_mirror_commit( $revision['path'], $revision['revision'] );

	if ( null === $sha ) {
		log_message( 'Built assets: no usable mirror commit for that revision (not built yet, or the lookup failed).' );
		return false;
	}

	log_message( 'Built assets: mirror commit ' . $sha . '.' );

	// Unique per process: concurrent runs may prepare the same revision.
	$work_dir = rtrim( sys_get_temp_dir(), '/' ) . '/wpt-built-assets-' . substr( $sha, 0, 12 ) . '-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
	$tarball  = $work_dir . '/mirror.tar.gz';
	$tree     = $work_dir . '/tree';
	$list     = $work_dir . '/files.txt';
	$cleanup  = 'rm -rf ' . escapeshellarg( $work_dir );

	$steps = array(
		'mkdir -p ' . escapeshellarg( $tree ),
		'wget' . ( $verbose ? '' : ' -q' ) . ' -O ' . escapeshellarg( $tarball ) . ' ' . escapeshellarg( 'https://github.com/WordPress/WordPress/archive/' . $sha . '.tar.gz' ),
		'tar -xzf ' . escapeshellarg( $tarball ) . ' -C ' . escapeshellarg( $tree ) . ' --strip-components=1',
		// Only the files the checkout ignores under src/ are build products; the rest is checked out already.
		'cd ' . escapeshellarg( $tree ) . ' && find wp-admin wp-includes wp-content/themes -type f | sed \'s|^|src/|\' | git -C ' . escapeshellarg( $checkout_dir ) . ' check-ignore --stdin | sed \'s|^src/||\' > ' . escapeshellarg( $list ),
	);

	foreach ( $steps as $step ) {
		log_message( $step );
		passthru( $step, $retval );

		if ( 0 !== $retval ) {
			log_message( 'Built assets: the step above failed with exit code ' . $retval . '.' );
			passthru( $cleanup );
			return false;
		}
	}

	$files = is_file( $list ) ? array_filter( file( $list, FILE_IGNORE_NEW_LINES ) ) : array();

	if ( array() === $files ) {
		log_message( 'Built assets: the mirror tree holds no file that the checkout ignores.' );
		passthru( $cleanup );
		return false;
	}

	$copy = 'rsync -a' . ( $verbose ? 'v' : '' ) . ' --files-from=' . escapeshellarg( $list ) . ' ' . escapeshellarg( $tree . '/' ) . ' ' . escapeshellarg( rtrim( $checkout_dir, '/' ) . '/src/' );
	log_message( $copy );
	passthru( $copy, $retval );

	if ( 0 !== $retval ) {
		log_message( 'Built assets: rsync failed with exit code ' . $retval . '.' );
		passthru( $cleanup );
		return false;
	}

	passthru( $cleanup );

	// A few files every build writes; their absence means the mirror tree is not what the tests need.
	$sentinels = array(
		'wp-includes/js/jquery/jquery.js',
		'wp-includes/js/dist/blocks.js',
		'wp-includes/css/dist/block-library/style.css',
		'wp-admin/js/common.js',
	);

	foreach ( $sentinels as $sentinel ) {
		if ( ! is_file( rtrim( $checkout_dir, '/' ) . '/src/' . $sentinel ) ) {
			log_message( 'Built assets: ' . $sentinel . ' is missing after the copy.' );
			return false;
		}
	}

	log_message( 'Built assets: ' . count( $files ) . ' files installed into src/ from mirror commit ' . substr( $sha, 0, 12 ) . '.' );

	return true;
}

/**
 * Collects details about the testing environment.
 *
 * The versions of PHP, PHP modules, database software, and system utilities
 * can impact the results of the test suite. This gathers the relevant details
 * to include in test report submissions.
 *
 * @return array An associative array containing detailed environment
 *               information. The array includes:
 *               - 'php_version': The current PHP version.
 *               - 'php_modules': An associative array of selected PHP modules and their versions.
 *               - 'system_utils': Versions of certain system utilities such as 'curl', 'imagemagick',
 *                 'graphicsmagick', and 'openssl'.
 *               - 'mysql_version': The version of the database server.
 *               - 'os_name': The name of the operating system.
 *               - 'os_version': The version of the operating system.
 *
 * @uses phpversion() to get the PHP version and module versions.
 *
 * @uses shell_exec() to execute system commands for retrieving OS details
 *                    and versions of utilities like curl and OpenSSL.
 *
 * @uses class_exists() to check for the availability of the Imagick and Gmagick
 *                      classes for version detection.
 */
function get_env_details() {

	$gd_info = array();
	if ( extension_loaded( 'gd' ) ) {
		$gd_info = gd_info();
	}
	$imagick_info = array();
	if ( extension_loaded( 'imagick' ) ) {
		$imagick_info = Imagick::queryFormats();
	}

	$wpt_db_host = trim( getenv( 'WPT_DB_HOST' ) );
	if ( ! $wpt_db_host ) {
		$wpt_db_host = 'localhost';
	}
	$wpt_db_user     = trim( getenv( 'WPT_DB_USER' ) );
	$wpt_db_password = getenv( 'WPT_DB_PASSWORD' );
	if ( false === $wpt_db_password ) {
		$wpt_db_password = '';
	}
	$wpt_db_name = trim( getenv( 'WPT_DB_NAME' ) );

	$env = array(
		'php_version'    => phpversion(),
		'php_modules'    => array(),
		'gd_info'        => $gd_info,
		'imagick_info'   => $imagick_info,
		'mysql_version'  => wpt_runner_get_db_server_version( $wpt_db_host, $wpt_db_user, $wpt_db_password, $wpt_db_name ),
		'system_utils'   => array(),
		'os_name'        => trim( shell_exec( 'uname -s' ) ),
		'os_version'     => trim( shell_exec( 'uname -r' ) ),
	);
	unset( $gd_info, $imagick_info );

	$php_modules = array(
		'bcmath',
		'ctype',
		'curl',
		'date',
		'dom',
		'exif',
		'fileinfo',
		'filter',
		'ftp',
		'gd',
		'gettext',
		'gmagick',
		'hash',
		'iconv',
		'imagick',
		'imap',
		'intl',
		'json',
		'libsodium',
		'libxml',
		'mbstring',
		'mcrypt',
		'mod_xml',
		'mysqli',
		'mysqlnd',
		'openssl',
		'pcre',
		'pdo_mysql',
		'soap',
		'sockets',
		'sodium',
		'xml',
		'xmlreader',
		'zip',
		'zlib',
	);
	foreach ( $php_modules as $php_module ) {
		$env['php_modules'][ $php_module ] = phpversion( $php_module );
	}

	function curl_selected_bits( $k ) {
		return in_array( $k, array( 'version', 'ssl_version', 'libz_version' ), true );
	}
	$curl_bits                   = curl_version();
	$env['system_utils']['curl'] = implode( ' ', array_values( array_filter( $curl_bits, 'curl_selected_bits', ARRAY_FILTER_USE_KEY ) ) );

	if ( class_exists( 'Imagick' ) ) {
		$imagick = new Imagick();
		$version = $imagick->getVersion();
		preg_match( '/Magick (\d+\.\d+\.\d+-\d+|\d+\.\d+\.\d+|\d+\.\d+\-\d+|\d+\.\d+)/', $version['versionString'], $version );
		$env['system_utils']['imagemagick'] = $version[1];
	} elseif ( class_exists( 'Gmagick' ) ) {
		$gmagick = new Gmagick();
		$version = $gmagick->getversion();
		preg_match( '/Magick (\d+\.\d+\.\d+-\d+|\d+\.\d+\.\d+|\d+\.\d+\-\d+|\d+\.\d+)/', $version['versionString'], $version );
		$env['system_utils']['graphicsmagick'] = $version[1];
	}

	$env['system_utils']['openssl'] = str_replace( 'OpenSSL ', '', trim( shell_exec( 'openssl version' ) ) );

	return $env;
}

/**
 * Drops the WordPress test tables so the next run starts clean.
 *
 * Stale rows survive the test suite's own install step, because WordPress
 * boots before the tables are dropped and writes data it loaded into memory,
 * such as user roles, back into the fresh tables. See issue #110.
 *
 * The tables live in the test environment, so when an SSH connection is
 * configured the cleanup-db.php script is piped to the remote PHP binary on
 * stdin. The script reads the database credentials from wp-tests-config.php
 * in the test directory, so no password appears on any command line.
 *
 * A failure is reported as a warning rather than stopping execution, so the
 * directory cleanup in cleanup.php always runs. Set the WPT_SKIP_DB_CLEANUP
 * environment variable to skip this step entirely.
 *
 * @param array $runner_vars Test runner configuration options.
 *
 * @uses log_message() to log the executed command and any warning.
 */
function cleanup_database( $runner_vars ) {
	if ( (bool) getenv( 'WPT_SKIP_DB_CLEANUP' ) ) {
		log_message( 'WPT_SKIP_DB_CLEANUP is set, skipping database cleanup.' );
		return;
	}

	$script = __DIR__ . '/cleanup-db.php';

	if ( ! empty( $runner_vars['WPT_SSH_CONNECT'] ) ) {
		$remote_command = $runner_vars['WPT_PHP_EXECUTABLE'] . ' -- ' . escapeshellarg( $runner_vars['WPT_TEST_DIR'] );
		$command        = 'ssh ' . $runner_vars['WPT_SSH_OPTIONS'] . ' ' . escapeshellarg( $runner_vars['WPT_SSH_CONNECT'] ) . ' ' . escapeshellarg( $remote_command ) . ' < ' . escapeshellarg( $script );
	} else {
		$command = $runner_vars['WPT_PHP_EXECUTABLE'] . ' ' . escapeshellarg( $script ) . ' ' . escapeshellarg( $runner_vars['WPT_TEST_DIR'] );
	}

	log_message( $command );
	passthru( $command, $return_code );

	if ( 0 !== $return_code ) {
		log_message( 'Warning: database cleanup did not complete, continuing with directory cleanup.' );
	}
}
