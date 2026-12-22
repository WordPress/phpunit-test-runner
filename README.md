# About the PHPUnit Test Runner

Hosting companies can have several to millions of websites hosted with WordPress, so it's important to make sure their configuration is as compatible as possible with the software.

To verify this compatibility, the WordPress Community provides a series of PHPUnit tests with which to check the operation of WordPress in any environment.

The Runner tests generates a report with the test results related to a bot user (a hosting company), and this captures and displays those test results at the [Host Test Result](https://make.wordpress.org/hosting/test-results/) page.

## What's the phpunit-test-runner

The [phpunit-test-runner](https://github.com/WordPress/phpunit-test-runner) is a tool designed to make it easier for hosting companies to run the WordPress project’s automated tests.

There is a [whole documentation about this tool](https://make.wordpress.org/hosting/test-results-getting-started/). Also, if you want, you can make your test results appear in the [Host Test Results](https://make.wordpress.org/hosting/test-results/) page of WordPress.

The tool can be run manually or through an automated system like Travis. To see how it works and the purpose of this document, will be shown how to run the tests manually.

---

# PHPUnit Test Runner

Thanks for running the WordPress PHPUnit test suite on your infrastructure. We appreciate you helping to ensure WordPress’s compatibility for your users.

If you haven't already, [please first read through the "Getting Started" documentation](https://make.wordpress.org/hosting/handbook/tests/).

The test suite runner is designed to be used without any file modification. Configuration happens with a series of environment variables (see [.env.default](.env.default) for an annotated overview).

At a high level, the test suite runner:

1. Prepares the test environment for the test suite.
2. Runs the PHPUnit tests in the test environment.
3. Reports the PHPUnit test results to WordPress.org
4. Cleans up the test suite environment.

## Quick setup

The test suite runner can be used in one of two ways:

1. With GitHub Actions, (or Travis, Circle, or another CI service) as the controller that connects to the remote test environment.
2. With the runner cloned to and run directly within the test environment.

For the second way, the [host tools](host-tools/README.md) do most of the work: `host-tools/setup.sh` creates `.env` with prompts, and `host-tools/testrunner.sh` runs the full test cycle in one step for cron.

The test runner is configured through environment variables, documented in [`.env.default`](.env.default). It shouldn't need any code modifications; in fact, please refrain from editing the scripts entirely, as it will make it easier to stay up to date.

With a direct Git clone, you can:

```bash
# Copy the default .env file.
cp .env.default .env

# Edit the .env file to define your variables.
vim .env

# Load your variables into scope.
source .env
```

In a CI service, you can set these environment variables through the service's web console. Importantly, the `WPT_SSH_CONNECT` environment variable determines whether the test suite is run locally or against a remote environment.

Concurrently run tests in the same environment by appending build ids to the test directory and table prefix:

```bash
export WPT_TEST_DIR=wp-test-runner-$TRAVIS_BUILD_NUMBER
export WPT_TABLE_PREFIX=wptests_$TRAVIS_BUILD_NUMBER\_
```

WordPress's temporary directory (the path returned by `get_temp_dir()`) is set to a `wp-temp` directory inside the test directory, so runs with their own `WPT_TEST_DIR` don't collide on fixed file names in the system temp directory.

Connect to a remote environment over SSH by having the CI job provision the SSH key:

```bash
# 1. Create a SSH key pair for the controller to use
ssh-keygen -t rsa -b 4096 -C "travis@travis-ci.org"

# 2. base64 encode the private key for use with the environment variable
cat ~/.ssh/id_rsa | base64 --wrap=0

# 3. Append id_rsa.pub to authorized_keys so the CI service can SSH in
cat ~/.ssh/id_rsa.pub >> ~/.ssh/authorized_keys
```

Use a more complex SSH connection process by creating an SSH alias:

```bash
# 1. Add the following to ~/.ssh/config to create a 'wpt' alias
Host wpt
  Hostname 123.45.67.89
  User wpt
  Port 1234

# 2. Use 'wpt' wherever you might normally use a SSH connection string
ssh wpt
```

## Requirements

To use the Runner, the following is required to test WordPress version 6.6 or later:

- Server / hosting (infrastructure) with the usual configuration you use
- A database where you can test (tables will be created and destroyed several times)
- PHP 7.4+
- MySQL 5.5.5+ / MariaDB 5.5.5+
- NodeJS 26.x / npm 11.x / grunt (WordPress trunk requires Node.js 24.18 or later and npm 11.16 or later, and `npm install` fails on older versions)
- PHP Composer
- Git, RSync, WGet, UnZip

A full list of compatible versions of PHP for each version of WordPress [can be found in the WordPress Core Handbook](https://make.wordpress.org/core/handbook/references/php-compatibility-and-wordpress-versions/).

Test environment:

- Writable filesystem for the entire test directory (see [#40910](https://core.trac.wordpress.org/ticket/40910)).
- Run with a non-root user, both for security and practical purposes (see [#44233](https://core.trac.wordpress.org/ticket/44233#comment:34)/[#46577](https://core.trac.wordpress.org/ticket/46577)).

### Database creation

_This is a simple example for MySQL / MariaDB._

```sql
CREATE DATABASE wordpressdatabase CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci;
GRANT ALL ON wordpressdatabase.* TO 'wordpressusername'@'localhost' IDENTIFIED BY 'wordpresspassword';
GRANT ALL ON wordpressdatabase.* TO 'wordpressusername'@'127.0.0.1' IDENTIFIED BY 'wordpresspassword';
FLUSH PRIVILEGES;
```

### NodeJS installation

_This is a simple example for Debian / Ubuntu._

```bash
curl -fsSL https://deb.nodesource.com/setup_26.x | sudo -E bash -
sudo apt -y install nodejs
sudo npm install -g npm@latest
nodejs --version
npm --version
```

### Why Node.js is needed

The PHPUnit test suite itself is written in PHP, but Node.js is required to prepare the WordPress source code before the tests can run.

The test runner uses `prepare.php` to set up a WordPress checkout and prepare it for PHPUnit. As part of this process, it runs the WordPress build tasks (`npm install && npm run build:dev`), including the Gutenberg build step (`build:gutenberg` in the [Gruntfile](https://github.com/WordPress/wordpress-develop/blob/trunk/Gruntfile.js)). This is necessary because some files used by WordPress Core are generated or assembled as part of the build process rather than being available directly in the `wordpress-develop` checkout. These files were removed from version control in [changeset 61438](https://core.trac.wordpress.org/changeset/61438).

The Gutenberg build step:

1. Uses the Gutenberg version pinned by WordPress Core (`gutenberg.sha` in `package.json`).
2. Downloads the corresponding pre-built Gutenberg artifact from GitHub Container Registry (`ghcr.io`). The download redirects to `pkg-containers.githubusercontent.com`, so the server must be able to connect to both domains.
3. Copies the required Gutenberg files into the WordPress `src/` directory.
4. Makes those files available to the WordPress installation that PHPUnit loads during the test run.

The PHPUnit test suite loads WordPress from the `src/` directory. Therefore, these build steps must complete successfully before the tests can run. If the Gutenberg files have not been prepared, the test suite can fail while loading WordPress because required files are missing, as happened with `src/wp-includes/build/routes.php` in [#292](https://github.com/WordPress/phpunit-test-runner/issues/292).

This is why Node.js and npm are requirements for the test runner even though the tests themselves are written in PHP.

#### Versions

The Node.js and npm versions must be compatible with the versions specified in the `engines` and `devEngines` fields of `wordpress-develop/package.json`. Because of these fields and the repository's `engine-strict` npm setting, using an unsupported Node.js or npm version causes `npm install` to fail, for example with `npm error code EBADDEVENGINES`.

#### Development build

`prepare.php` runs the development build (`npm run build:dev`), the same build that WordPress Core's own PHPUnit workflow runs. It writes the built files into `src/`, which the tests load, and skips the production `build/` directory. [#244](https://github.com/WordPress/phpunit-test-runner/issues/244) tracks ways to make this step smaller.

### PHP Composer

_This is a simple example for Debian / Ubuntu._

```bash
curl -sS https://getcomposer.org/installer -o composer-setup.php
php composer-setup.php --install-dir=/usr/local/bin --filename=composer
composer --version
```

### Git

_This is a simple example for Debian / Ubuntu._

```bash
apt -y install git
git --version
```

## Installing the Runner

First, download the software. This example use `/home/wptestrunner/` folder, but set the best for this environment.

```
cd /home/wptestrunner/
git clone https://github.com/WordPress/phpunit-test-runner.git
cd phpunit-test-runner/
```

## Configuring the Runner

The fastest way is the setup script. It checks the required software, asks for the database credentials and the report API key, tests the database connection, and creates `.env`:

```
./host-tools/setup.sh
```

To configure the runner by hand, make a copy of the example file and then configure it.

```
cp .env.default .env
vim .env
```

This is the default configuraton file:

```
###
# Configuration environment variables used by the test runner
#
# # Create a copy for your local environment
# $ cp .env.default .env
#
# # Make any necessary changes to the default values
# $ vim .env
#
# # Load your variables into your environment
# $ source .env
###

# Path to the directory where files can be prepared before being delivered to
# the environment.
export WPT_PREPARE_DIR="/tmp/wp-test-runner"

# Path to the directory where the WordPress develop checkout can be placed and
# tests can be run. When running tests in the same environment, set WPT_TEST_DIR
# to WPT_PREPARE_DIR
export WPT_TEST_DIR="/tmp/wp-test-runner"

# API key to authenticate with the reporting service in 'username:password'
# format.
export WPT_REPORT_API_KEY=""

# (Optionally) define an alternate reporting URL
export WPT_REPORT_URL=""

# Credentials for a database that can be written to and reset.
# WARNING!!! This database will be destroyed between tests. Only use safe
# database credentials. Please note that you must escape _or_ refrain from
# using # as special character in your credentials.
export WPT_DB_NAME=""
export WPT_DB_USER=""
export WPT_DB_PASSWORD=""
export WPT_DB_HOST=""

# (Optionally) set a custom table prefix to permit concurrency against the same
# database.
export WPT_TABLE_PREFIX=${WPT_TABLE_PREFIX-wptests_}

# (Optionally) define the PHP executable to be called
export WPT_PHP_EXECUTABLE=${WPT_PHP_EXECUTABLE-php}

# (Optionally) define the PHPUnit command execution call.
# Use if `php phpunit.phar` can't be called directly for some reason.
export WPT_PHPUNIT_CMD=""

# (Optionally) add arguments to the default PHPUnit command, for example to
# leave out a test that fails for a known reason. Ignored when WPT_PHPUNIT_CMD
# is set. See "Skipping tests that fail for a known reason" in README.md.
export WPT_PHPUNIT_ARGS=""

# (Optionally) define the command execution to remove the test directory
# Use if `rm -rf` can't be called directly for some reason. Include the `-f`
# flag, or removal stops to ask about write-protected files such as git objects.
export WPT_RM_TEST_DIR_CMD=""

# (Optionally) skip dropping the test tables from the database during cleanup.
# Use if you manage the database yourself and want to keep the tables.
export WPT_SKIP_DB_CLEANUP=""

# SSH connection string (can also be an alias).
# Leave empty if tests are meant to run in the same environment.
export WPT_SSH_CONNECT=""

# Any options to be passed to the SSH connection
# Defaults to '-o StrictHostKeyChecking=no'
export WPT_SSH_OPTIONS=""

# SSH private key, base64 encoded.
export WPT_SSH_PRIVATE_KEY_BASE64=""

# Output logging
# Use 'verbose' to increase verbosity; also runs npm with --loglevel=silly
export WPT_DEBUG=""

# WordPress flavor
# 0 = WordPress (simple version)
# 1 = WordPress Multisite
export WPT_FLAVOR=0

# Extra tests (groups)
# 0 = none
# 1 = ajax
# 2 = ms-files
# 3 = external-http
export WPT_EXTRATESTS=0
````

### Configuration file

And this could be an example of each part:

**Preparation directory**

Path to the directory where files can be prepared before being delivered to the environment.

Usually can be a /tmp/ folder so it does everything temporary. 

```
export WPT_PREPARE_DIR="/tmp/wp-test-runner"
```

**Test directory**

Path to the directory where the WordPress develop checkout can be placed and tests can be run. When running tests in the same environment, set WPT_TEST_DIR to WPT_PREPARE_DIR equally. WordPress's temporary directory (`WP_TEMP_DIR`) is set to a `wp-temp` directory inside this path.


```
export WPT_TEST_DIR="/tmp/wp-test-runner"
```

**API KEY**

API key to authenticate with the reporting service in 'username:password' format. This is only needed if you want to publish your results in the WordPress site, so data can help developers to improve WordPress.

Read: [How to report: Creating your bot for WordPress.org](https://make.wordpress.org/hosting/handbook/tests/#how-to-report-creating-your-bot-for-wordpress-org)

```
export WPT_REPORT_API_KEY="userbot:12345ABCDE67890F"
```

**Reporting URL**

(Optionally) Define an alternate reporting URL, if you are running your own website.

It should look like:
`https://reporter.example.com/wp-json/wp-unit-test-api/v1/results`

``` 
export WPT_REPORT_URL="https://reporter.example.com/wp-json/wp-unit-test-api/v1/results"
```

**Database credentials**

Credentials for a database that can be written to and reset.

WARNING: This database will be destroyed between tests. Only use safe database credentials.

Please note that you must escape _or_ refrain from using # as special character in your credentials.


```
export WPT_DB_NAME="testbot"
export WPT_DB_USER="wpuser"
export WPT_DB_PASSWORD="wppassword"
export WPT_DB_HOST="localhost"
```

**Tables Custom prefix**

(Optionally) Set a custom table prefix to allow concurrency against the same database. This is very useful if you activate the multi-php or multi-environment part.

```
export WPT_TABLE_PREFIX=${WPT_TABLE_PREFIX-wptests_}
```

**PHP versions**

_There are two options for backward compatibility._

The first one is the binary file / path for the default PHP. If it's empty it will use "php" as the command.

```
export WPT_PHP_EXECUTABLE=${WPT_PHP_EXECUTABLE-php}
```

The second one is the optional part. This allow to test more than one PHP versions. The format to use is:

_majorversion1=binary_path1;majorversion2=binary_path2_

or, something like:

`8.1=/bin/php8.1;8.2=/bin/php8.2;8.3=/bin/php8.3`

Use as much versions as you want, but it will take more time. The idea is to put all the versions offered to users.

```
export WPT_PHP_EXECUTABLE_MULTI="7.4=/bin/php7.4;8.3=/bin/php8.3"
```

**PHPUnit execution call**

(Optionally) define the PHPUnit command execution call. Use if `php phpunit.phar` can't be called directly for some reason.

```
export WPT_PHPUNIT_CMD=""
```

**PHPUnit arguments**

(Optionally) add arguments to the default PHPUnit command, for example to leave out a test that fails for a known reason. Ignored when `WPT_PHPUNIT_CMD` is set. See [Skipping tests that fail for a known reason](#skipping-tests-that-fail-for-a-known-reason).

```
export WPT_PHPUNIT_ARGS=""
```

**Remove directory command**

(Optionally) define the command execution to remove the test directory. Use if `rm -rf` can't be called directly for some reason. Include the `-f` flag, or removal stops to ask about write-protected files such as git objects, and cleanup waits for input that never arrives.

```
export WPT_RM_TEST_DIR_CMD=""
```

**SSH connection**

SSH connection string (can also be an alias). Leave empty if tests are meant to run in the same environment.

```
export WPT_SSH_CONNECT=""
```

**SSH connection options**

Any options to be passed to the SSH connection. Defaults to `-o StrictHostKeyChecking=no`.

```
export WPT_SSH_OPTIONS=""
```

**SSH private key**

SSH private key, base64 encoded.

```
export WPT_SSH_PRIVATE_KEY_BASE64=""
```

**Output logging**

Output logging. Use 'verbose' to increase verbosity. When set, the npm install and build commands during preparation also run with `--loglevel=silly`.

```
export WPT_DEBUG=""
```

**WordPress flavor**

tests can check a simple WordPress installation or a WordPress Multisite installation. Pick your favor:

Use `0` for a simple WordPress or `1` for a WordPress Multisite.

```
export WPT_FLAVOR=0
```

**Extra tests (groups)**

- `0` = none
- `1` = ajax
- `2` = ms-files
- `3` = external-http

```
export WPT_EXTRATESTS=0
```

Configure the folder where the WordPress software downloads and the database accesses will be made in order to prepare the tests.

## Preparing the environment

Before performing the first test, let’s update all the components. This process can be run before each test in this environment if wanted to keep it up to date, although it will depend more if it is in a production environment.

```
cd /home/wptestrunner/phpunit-test-runner/
git pull
source .env
git checkout master
```

If you want to check a different branch, you can change it doing:

```bash
git checkout example-branch
```

## Preparing the test

Now there is the environment ready, run the test preparation.

```bash
php prepare.php
```

The system will run a long series of installations, configurations and compilations of different elements in order to prepare the test. If warnings and warnings come out you should not worry too much, as it is quite normal. At the end of the process it will warn you if it needs something it doesn't have. If it works, you should see something like this at the end:

```
Success: Prepared environment.
```

Now that the environment has been prepared, the next step is to run the tests for the first time.

## Running the test

Now that the environment is ready, let’s run the tests. To do this, execute the file that will perform it.

```bash
php test.php
```

What do the symbols mean?

`.` → Each dot means that the test has been passed correctly.

`S` → It means the test has been skipped. This is usually because these tests are only valid in certain configurations.

`F` → Means that the test has failed. Information about why this happened is displayed at the end.

`E` → It means that the test has failed due to a PHP error, which can be an error, warning or notice.

`I` → Means that the test has been marked as incomplete.

`R` → Means that the test has been marked as risky, for example because it printed output.

At the end of the run, PHPUnit lists the tests with errors, warnings, or failures, then the risky, incomplete, and skipped tests, each with the reason it gives. The incomplete and skipped tests are listed because the runner's default PHPUnit command includes `--verbose`; add it to a custom `WPT_PHPUNIT_CMD` to see them there too. A skipped test often points to something the environment does not have, such as a PHP extension, so this list is worth reading even when no test fails. For example:

```
There were 62 skipped tests:
...
56) Tests_Sitemaps_wpSitemapsRenderer::test_get_sitemap_index_xml
This test requires the XSL extension.
```

`junit.xml` marks skipped and incomplete tests without the reason, so the reasons are only in this output. They are not part of the report sent to WordPress.org.

If you follow these steps, everything should work perfectly and not make any mistakes. In case you get any error, it may be normal due to some missing adjustment or extension of PHP, among others. We recommend that you adjust the configuration until it works correctly. After all, this tool is to help you improve the optimal configuration for WordPress in that infrastructure.

### Skipping tests that fail for a known reason

If a test fails on your infrastructure for a reason you already know about, you can leave it out with `WPT_PHPUNIT_ARGS`. Its value is added to the end of the default PHPUnit command. It is ignored when `WPT_PHPUNIT_CMD` is set, because that variable replaces the whole command. Tests left out this way do not run, so they are not part of the results you report.

To leave out one test, use `--filter` with a pattern that matches every test except that one. Use the test name as PHPUnit prints it in the list of failures, in the form `Class::method`. The pattern also leaves out every data set of that test, and keeps tests whose names only start the same way.

```
export WPT_PHPUNIT_ARGS="--filter '/^(?!Tests_Image_Editor_Imagick::test_resizes_are_small_for_16bit_images( |$))/'"
```

Keep the single quotes around the pattern. The runner passes the value to a shell, and to the remote shell when `WPT_SSH_CONNECT` is set.

To leave out a whole group of tests, use `--exclude-group`. PHPUnit then excludes only the groups given on the command line and ignores the `<exclude>` list in its configuration file, so groups that are normally left out, such as `ajax` and `external-http`, would run. Add that list to the value as well, copied from the configuration your run uses in your WordPress checkout: `phpunit.xml.dist`, or `tests/phpunit/multisite.xml` when `WPT_FLAVOR` is `1`. The two lists differ. With the lists in WordPress trunk today, that is:

For `WPT_FLAVOR=0`:

```
export WPT_PHPUNIT_ARGS="--exclude-group the-failing-group,ajax,ms-files,ms-required,external-http,html-api-web-platform-tests"
```

For `WPT_FLAVOR=1`:

```
export WPT_PHPUNIT_ARGS="--exclude-group the-failing-group,ajax,ms-files,ms-excluded,external-http,oembed-headers,html-api-web-platform-tests"
```

When `WPT_EXTRATESTS` is not `0`, the runner already limits the run to one group, and the `<exclude>` list does not apply. In that case, list only the group you want to leave out. Listing the group that `WPT_EXTRATESTS` selects would leave no tests to run.

## Creating a report

Even if the test has failed, a report will be made. The first one shows the information about our environment. Among the most important elements are the extensions that are commonly used in WordPress and some utilities that are also generally useful.

```bash
cat /tmp/wp-test-runner/tests/phpunit/build/logs/env.json
```

The content of this file is somewhat similar to this:

```bash
{
  "php_version": "7.4.5",
  "php_modules": {
    "bcmath": false,
    "curl": "7.4.5",
    "filter": "7.4.5",
    "gd": false,
    "libsodium": false,
    "mcrypt": false,
    "mod_xml": false,
    "mysqli": "7.4.5",
    "imagick": false,
    "pcre": "7.4.5",
    "xml": "7.4.5",
    "xmlreader": "7.4.5",
    "zlib": "7.4.5"
  },
  "system_utils": {
    "curl": "7.58.0 (x86_64-pc-linux-gnu) libcurl\/7.58.0 OpenSSL\/1.1.1g zlib\/1.2.11 libidn2\/2.3.0 libpsl\/0.19.1 (+libidn2\/2.0.4) nghttp2\/1.30.0 librtmp\/2.3",
    "ghostscript": "",
    "imagemagick": false,
    "openssl": "1.1.1g 21 Apr 2020"
  },
  "mysql_version": "mysql Ver 15.1 Distrib 10.4.12-MariaDB, for debian-linux-gnu (x86_64) using readline 5.2",
  "os_name": "Linux",
  "os_version": "4.15.0-20-generic"
}
```

In addition to this report, a definitive file with all the information of what happened in the tests. This is the one that includes all the tests that are made (more than 20,000) giving information of the time that they take to be executed, problems that have arisen…

```bash
cat /tmp/wp-test-runner/tests/phpunit/build/logs/junit.xml
```

At this point we can generate the reports by sending them to WordPress.org, if necessary. Even if you haven’t included the WordPress user (see below for how to create it), you can still run this file.

```bash
php report.php
```

## Cleaning up the environment for other tests

Having the tests working, all that remains is to delete all the files that have been created so that we can start over. To do this, execute the following command:

```bash
php cleanup.php
```

This also drops the test tables from the database, reading the credentials from the `wp-tests-config.php` file in the test directory. Without this step, data from a previous run can survive into the next one, because the test suite loads some of it (such as user roles) into memory before it recreates the tables. Set the `WPT_SKIP_DB_CLEANUP` environment variable if you manage the database yourself and want to keep the tables.

## Automatic running

There are many ways to execute tests automatically. In many cases, it will depend on what you want to do and test.

Keep in mind some aspects:

- Tests usually take several minutes, but the system includes a mechanism to avoid repeating them. This can result in durations ranging from hours to seconds.
- When configuring the system, ensure that tests do not overlap by implementing a system that prevents a test from being re-executed if it is already running.
- Tests update their software. The configuration file is typically compatible with previous versions.

Some suggestions:

- Create a script (for example, in Bash) that includes all the steps to execute, including:
	- Updating the Git branch
	- Loading the configuration file
	- Executing the 4 steps / PHP files.
- Use a task scheduling system:
  - Using cron
  - Using systemd.timer

### Script en Bash

The runner includes a ready-made script for this: [`host-tools/testrunner.sh`](host-tools/testrunner.sh). It updates the runner and runs the 4 steps. It also runs the report when a test fails, cleans up when a step fails or the run is stopped, and stops when another run is still active. A run killed before cleanup can run stops the next run until `cleanup.php` removes its checkout. Replace `/path/to/phpunit-test-runner` with the directory of your clone, and use it in place of the example below:

```bash
bash /path/to/phpunit-test-runner/host-tools/testrunner.sh
```

This is a simple example of a Bash script that could be placed in the directory above the software. For example, at `/home/wptestrunner/`.

```bash
cat > /home/wptestrunner/testrunner.sh << EOF
cd /home/wptestrunner/phpunit-test-runner/
git pull
git checkout master
source .env
php prepare.php
php test.php
php report.php
php cleanup.php
EOF
chmod +x /home/wptestrunner/testrunner.sh
```

From this moment on, if you run `bash /home/wptestrunner/testrunner.sh`, the test will execute once.

### systemd timer

The best way to run this test is to create a cron that runs everything. Having in mind that the tests can overlap, the best way can be using a systemd timer and the bash script.

```bash
cat > /etc/systemd/system/testrunner.service << EOF
[Unit]
Description=WordPress PHPUnit Test Runner
[Service]
Type=oneshot
ExecStart=bash /home/wptestrunner/testrunner.sh
User=wptestrunner
Group=wptestrunner
EOF
```

```bash
cat > /etc/systemd/system/testrunner.timer << EOF
[Unit]
Description=WordPress PHPUnit Test Runner
[Timer]
OnCalendar=*-*-* *:*:00
Persistent=true
[Install]
WantedBy=timers.target
EOF
```

```bash
systemctl daemon-reload
systemctl enable testrunner.timer
systemctl start testrunner.timer
systemctl status testrunner.timer
```

If you want to check how is everything working...

```bash
journalctl -u testrunner.timer
journalctl -n 120 -u testrunner.service
```

### Docker

The runner can also be run in containers, with a disposable database, using [Docker Compose](https://docs.docker.com/compose/). The image in [`docker/Dockerfile`](docker/Dockerfile) installs PHP with the extensions the test suite uses, Composer, Node.js, Git, rsync, and an SSH client, so nothing needs to be installed on the host besides Docker.

```bash
mkdir -p output
WPT_UID=$(id -u) docker compose up --build --abort-on-container-exit --exit-code-from runner
docker compose down --volumes
```

This runs `prepare.php`, `test.php`, `report.php`, and `cleanup.php` in order. The test and report steps are skipped when preparing the environment fails, and the cleanup step always runs. The command exits with the exit code of the first step that failed.

When the run finishes, the `output/` directory contains:

- `prepare.log`, `test.log`, `report.log`, and `cleanup.log`: the output of each step.
- `junit.xml` and `env.json`: the test results and environment details.
- `summary.md`: a Markdown summary of the steps, the test results, and any failures.

The PHP and database versions are chosen with environment variables. Any variable from [`.env.default`](.env.default) that is listed in [`compose.yaml`](compose.yaml) is passed through to the runner, so setting `WPT_REPORT_API_KEY` reports the results to WordPress.org.

```bash
PHP_VERSION=8.1 WPT_DB_IMAGE=mariadb:10.6 docker compose up --build --abort-on-container-exit --exit-code-from runner
```

`PHP_VERSION` is any tag of the official [`php`](https://hub.docker.com/_/php) image. The PHP 7.x images are built on Debian releases that no longer receive updates, so the image may fail to build for them.

Set `WPT_IGNORE_TEST_FAILURES=1` to exit with 0 when WordPress tests fail but every runner step worked. A test run that produces no `junit.xml` results still fails.

To open a shell in the runner image instead, use `docker compose run --rm runner bash`.

The [Container Tests](.github/workflows/container-tests.yml) workflow runs the same setup on every pull request. It shows the summary on the workflow run and uploads the `output/` directory as an artifact. The [Container Tests Report](.github/workflows/container-tests-report.yml) workflow then posts the summaries as a comment on the pull request, and updates that comment on later runs.

## Staying up to date

New versions of the runner are published as [releases](https://github.com/WordPress/phpunit-test-runner/releases) with a version tag, for example `v1.1.0`. The major version tag (for example `v1`) always points to the latest release of that major version.

To get a notification for each new release, open the repository on GitHub, click **Watch**, choose **Custom** and select **Releases**.

How to update depends on how the runner is installed:

- **Git clone:** run `git pull` on `master`, as [`host-tools/testrunner.sh`](host-tools/testrunner.sh) does before each run. To stay on a release instead, run `git fetch --tags` and `git checkout v1.1.0` (use the latest tag), and set `WPT_SKIP_UPDATE=1` so `testrunner.sh` does not pull `master` again.
- **Fork running the GitHub Actions workflow:** forks do not update on their own. Click **Sync fork** on the fork page, or run `gh repo sync your-user/phpunit-test-runner`.
- **GitHub Actions in another repository:** this needs the `wordpress-host-test` action from [#245](https://github.com/WordPress/phpunit-test-runner/pull/245), which is not merged yet. After it is merged, pin the `uses:` line to a release tag that includes the action, and let Dependabot open a pull request when a new release is out. For example, with `uses: WordPress/phpunit-test-runner/.github/actions/wordpress-host-test@v1.1.0` in your workflow, add this `.github/dependabot.yml` to your repository:

```yaml
version: 2
updates:
  - package-ecosystem: "github-actions"
    directory: "/"
    schedule:
      interval: "weekly"
```

### Releasing a new version

Patch releases are automatic. Every Monday the [Release](.github/workflows/release.yml) workflow releases the next patch version when the runner has changed since the last tag. Changes to workflows, issue templates, documentation and the coding standards tools (such as `composer.json`) do not count. The automation starts after a maintainer pushes the first `v` tag. Start with `v1.1.0` or later, because the older `1.0.0` tag already has a release named "v1.0.0".

For maintainers: to release a minor or major version, or to release without waiting, push a version tag from `master`, for example:

```bash
git tag v1.1.0
git push origin v1.1.0
```

The [Release](.github/workflows/release.yml) workflow then creates the GitHub release with generated release notes and moves the major version tag (`v1`) to the same commit. Use a new major version (push `v2.0.0`, and the workflow moves `v2`) for changes that break existing setups, such as a renamed environment variable or a changed action input. Tag it soon after the merge, or the weekly run releases the change as a patch.

## Contributing

If you have questions about the process or run into test failures along the way, please [open an issue in the project repository](https://github.com/WordPress/phpunit-test-runner/issues) and we’ll help diagnose/get the documentation updated. Alternatively, you can also pop into the `#hosting` channel on [WordPress.org Slack](https://make.wordpress.org/chat/) for help.

## License

See [LICENSE](LICENSE) for project license.
