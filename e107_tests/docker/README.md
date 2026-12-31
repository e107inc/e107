# Docker test environments

A self-contained way to spin up isolated, per-worktree LAMP stacks so you (or
an agent) can verify changes against a specific PHP + MySQL/MariaDB combo
without contending for a shared dev VM.

## Why this exists

The legacy flow assumed one developer with one configured VM (described by
`e107_tests/config.yml`). That model breaks down as soon as more than one
parallel worker (human or AI) wants to run tests at the same time, or wants
to try a different PHP/DB version. This harness gives every worktree its own
short-lived stack, ready in under a minute and torn down with one command.

## Requirements

- Docker (or Podman with `podman-docker` so the `docker` CLI works), with the
  `docker compose` plugin.
- A worktree of this repo. The worktree itself is bind-mounted into the
  container; your edits are live immediately.

## Quickstart

```sh
# Default: PHP 8.5 + MariaDB 10.11
e107_tests/bin/e107-tests up

# See where the running site lives, plus DB credentials
e107_tests/bin/e107-tests urls

# Run tests
e107_tests/bin/e107-tests run unit
e107_tests/bin/e107-tests run acceptance

# WebDriver runs over either scheme; some tests only exist on one of them
e107_tests/bin/e107-tests run webdriver --env http
e107_tests/bin/e107-tests run webdriver --env tls

# Want a browsable, installed e107 site instead of a bare stack?
e107_tests/bin/e107-tests up --install-site     # admin login: admin / x107

# Serve the site from a subdirectory, the way most e107 installs are deployed
e107_tests/bin/e107-tests up --base-path e107   # site at http://web/e107/

# When you're done
e107_tests/bin/e107-tests down
```

`e107-tests help` is the canonical command reference.

### Docroot or subdirectory

`--base-path DIR` aliases `DIR` onto the same document root and points the
suites at it. One tree, reachable both ways, so the only thing that changes is
the request path.

That is worth having because e107 derives `e_HTTP` from the request and scopes
its session cookie, its redirects and every generated link to it. A test that
assumes `/` therefore passes on a docroot stack and cannot pass on a
subdirectory one, and the failure looks like the application misbehaving rather
than the test asking the wrong question. CI runs both layouts for exactly this
reason: the subdirectory legs have already caught assertions that were quietly
passing for the wrong reason.

`--no-browser` brings up `db` and `web` only. Nothing but the WebDriver suite
needs the browser, and its image is built on the first `up` that does.

### HTTP and HTTPS

The web container serves the same document root on both `http://web/` and
`https://web/`, with a self-signed certificate generated when the image is
built. The second scheme is not a nicety: a browser appends the `Sec-Fetch-*`
headers only when the request URL is a potentially trustworthy URL, so e107's
browser-only CSRF modes can only be exercised over TLS, and their softening
back to a token can only be exercised over plain HTTP. `--env tls` sets
`acceptInsecureCerts`, which leaves the page a secure context and the headers
intact.

## Choosing a matrix combo

```sh
e107_tests/bin/e107-tests up --php 8.4 --db mysql:8.0
e107_tests/bin/e107-tests up --php 8.1 --db mariadb:10.6 --xdebug
e107_tests/bin/e107-tests up --php 5.6 --db mariadb:10.6   # yes, really
```

Each combo gets its own compose project, its own random host ports, its own
tmpfs database, and its own dependency (vendor) volume. You can run several
at once; `e107-tests list` shows every harness env on the machine, across
all worktrees, and marks this worktree's active one with `*`.

Validated PHP versions: `5.6`, `7.0`, `7.4`, `8.1`, `8.2`, `8.3`, `8.4`, `8.5`,
`8.6`.
Validated DB images: `mariadb:10.6`, `mariadb:10.11`, `mariadb:11.4`,
`mysql:5.7`, `mysql:8.0`. Anything supported by the upstream
`php:<ver>-apache` or `mariadb`/`mysql` Docker Hub images should work.

DB flavor notes (the wrapper handles these automatically):

- `mysql:5.*` doesn't know the `utf8mb3` charset alias, so the server is
  started with plain `utf8` there.
- `mysql:8.0`-`8.3` are started with
  `--default-authentication-plugin=mysql_native_password` so pre-7.4 PHP
  clients can authenticate. `mysql:8.4` only gets the plugin enabled, and
  `mysql:9` removed it entirely; don't pair legacy PHP with those.

## Legacy PHP

Each `php:<ver>-apache` image sits on whichever Debian release upstream last
built it on. Debian publishes a release on `archive.debian.org` around the
time it leaves support and drops it from the main mirrors some time later;
while the two overlap, the main mirror's package pool is already being
cleared behind indexes that still answer, so a build that stays there fails
part-way through `apt-get install`. At build time `debian-archive.sh` probes
the archive for every suite the image's apt sources name: once the archive
serves any of them, the image uses the archive for those and drops the rest,
and a release the archive does not know is left alone. If the archive cannot
be asked at all, the sources stay as shipped and the build log says so; if it
serves part of a release and could not be asked about the rest, the build
stops rather than guess. apt authentication is relaxed only where apt reports
the archive's repository as not signed, which is the case for the oldest
releases; these are throwaway test containers. Nothing names a release, so
the build keeps working as Bookworm and Trixie follow.
The Dockerfile also picks version-appropriate gd/xdebug builds and installs
the same Composer bootstrap, which auto-selects Composer 2.2 LTS on old PHP.

`master`'s `e107_tests/composer.json` carries union constraints (for example
`codeception/codeception: "^4.2 || >=5.0.11"`), and `composer.php5.6.lock`
and `composer.php7.4.lock` pin what they resolve to on those PHPs, so legacy
containers install a known dependency set on this branch too: see "One lock
per PHP range" below.
Grafted old tags and `release/v2.3.x` worktrees bring their own constraints
and locks; on a tree whose constraints can't resolve on the container's PHP,
`install` surfaces composer's error untouched.

## Dependencies: per-env vendor, no lock churn

Every env mounts a named volume over `e107_tests/vendor`, so:

- Two stacks with different PHP versions never poison each other's vendor
  tree, even in the same worktree.
- The repo's lock files are rewritten by `relock` alone, never by `up`,
  `install` or `run`.

`up`/`install` run `composer install` against the newest committed lock the
env's PHP can take (CI parity). Only when no committed lock fits does the
harness say so on one loud line and fall back to a per-env `composer update`
whose lock lives inside the volume, not in your worktree; that line means a
PHP range has no lock yet (see below). `run` preflights for drift
(composer.json or lock edits, branch switches, PHP changes) and reinstalls
automatically.

The worktree's own `e107_tests/vendor/` directory is yours: the harness
neither writes nor reads it. If you want IDE autocompletion for Codeception,
run `composer install` in `e107_tests/` on the host yourself.

### One lock per PHP range

`composer.json` uses union constraints because one file has to serve every
cell in the PHP 5.6-8.6 matrix, and composer picks the highest branch the
running PHP can satisfy. What it picks depends on where upstream dropped a
PHP version, so one lock cannot serve the whole range; there is one per
range instead, each resolved on the oldest PHP it serves so every newer PHP
in the range installs it unchanged (JSON can't carry comments, so the
rationale lives here):

- `composer.lock`: resolved on the PHP that `config.platform.php` in
  `composer.json` declares (8.1), and installed as-is on every newer PHP its
  packages accept.
- `composer.php7.4.lock`: resolved on PHP 7.4 and installed on 7.4 and 8.0.
  Codeception 4.2 with the 1.x modules, Twig 1.x and PHPUnit 9.
- `composer.php5.6.lock`: resolved on PHP 5.6 and installed on 5.6 and 7.0.
  Codeception 4.2 with the 1.x modules, Twig 1.x and PHPUnit 5.7.

Composer 2.9 and later refuse to resolve any release carrying a Packagist
security advisory, which on PHP 7.4 leaves no installable Twig at all (every
release below 3.20 has one, and the ones above need PHP 8.1). `composer.json`
turns that resolution-time block off (`config.audit.block-insecure`): the
harness is dev-only and never ships, and `composer audit` still reports the
advisories after an install.

An env tries `composer.lock` first, then each `composer.php<floor>.lock`
from the newest floor down, and installs the first one whose platform
requirements its PHP meets. A PHP that none fits falls back to a live
`composer update`, and says so; the fix is to add an empty
`composer.php<floor>.lock` for that range and run `relock`.

There is deliberately no `behat/gherkin` cap: gherkin >=4.13 requires PHP
8.1, so legacy cells can never reach the release that breaks Codeception
4.x's loader, and modern cells run Codeception 5.x, which is fine with it.

### Upgrading the dependencies

`relock` regenerates every committed lock inside an env on the PHP it is
resolved for, and leaves the diff for you to review:

```sh
e107_tests/bin/e107-tests relock                      # every lock
e107_tests/bin/e107-tests relock composer.php5.6.lock # one of them
e107_tests/bin/e107-tests up --php 8.1 && e107_tests/bin/e107-tests run unit
```

Generating a lock on its own floor matters twice over: the resolution is
the one that PHP's Composer makes (the php:5.6 image ships Composer 2.2,
which predates the advisory block that a current Composer applies to
PHPUnit 5.7), and `check-platform-reqs` is checked on the real interpreter.
`relock` needs `php` on the host to read the floor out of `composer.json`.

## How the wiring works

- `e107-tests up` writes `e107_tests/config.docker.yml` pointing Codeception
  at the running stack. Config order is **sample → yml → docker → local**,
  so your existing `config.yml` (if any) and `config.local.yml` still work:
  - `config.yml` keeps describing your VM-based flow.
  - `config.docker.yml` (managed by this tool) overrides while a stack is up.
  - `config.local.yml` always wins for personal tweaks.
- The worktree's app root is bind-mounted at `/var/www/html`, so file edits
  on the host show up in Apache immediately; no rebuild for application changes.
  `http://web/` serves it as it is, for `up --install-site` and for poking at
  by hand; the suites run in sandboxes over it (see below).
- The web container also has PHP CLI, Composer, and git, so `e107-tests run`
  invokes Codeception inside the container against the same filesystem
  Apache is serving.
- The WebDriver suite drives a dedicated browser container: Chrome's headless
  shell on the stable channel (`chromedp/headless-shell:stable`) with the
  chromedriver of the same version (`browser.Dockerfile`). Both the acceptance
  and WebDriver suites reach their sandbox the same way (`http://sbN.web.test/`), so
  they exercise the same HTTP interface.
- `up` builds the web and browser images only if they are missing and reuses
  them otherwise, so an image built earlier or restored from CI's cache is
  picked up without a rebuild. Each tag carries a hash of what its image is
  built from (`e107-tests image` prints them): `browser.Dockerfile` for the
  browser, and every other file in `docker/` but the compose files and the
  docs for the web image. So branches whose Dockerfiles, entrypoint or vhosts
  differ never share an image.
- Database state lives on tmpfs. `down` is a true reset; no leftover state.
- The suites, and a site from `up --install-site`, connect as the `e107`
  account, which holds ALL PRIVILEGES on its own databases (`e107`, the
  sandboxes' `e107_s*` and, while a run installs it, the site template they
  are copied from, `e107_t*`) and no global privilege: what a hosting control
  panel issues, so a pass here is a pass there. Root exists for `reset`, `sql`,
  `db-shell` and the suite runner's database copies only.

## State lives in Docker, not in files

There are no state files. Every container and volume the harness creates
carries `e107.tests.*` labels (PHP version, DB image, worktree path, xdebug),
and every command except `up` rediscovers its env from those labels via
`docker compose -p <project>`. Practical consequences:

- `e107-tests list` sees every env on the machine, from any worktree.
- `e107-tests --env <project> <cmd>` reaches any env from anywhere. `urls`,
  `status` and `logs` read another worktree's env as given; a command that
  writes to it or runs tests in it refuses, naming the worktree it belongs to,
  unless `--force` comes before the command. `--worktree <that worktree>`
  drives it without one.
- The only per-worktree file is `config.docker.yml`, which Codeception needs
  anyway; its `Generated for project:` header marks the worktree's active env.
- `e107-tests gc` removes the volumes of envs that no longer have containers
  (a downed stack's vendor/composer caches rebuild on the next `up`), and
  `gc --worktrees-gone` tears down stacks whose worktree was deleted.

Changing a flag on an env that already exists is supported: `up --xdebug` on
a stack brought up without it recreates the containers on the xdebug image
rather than erroring or quietly doing nothing, and says which way it is
switching the env as it goes. The catch is that `up` only rewrites the labels
of the services it brings up, so a partial-scope `up` leaves the others
carrying the labels of the run that created them; `--no-browser` is the
reachable case, its browser container surviving the switch untouched. `up`
fails if the labels it leaves behind disagree with the flags it was given, and
the answer when that happens is `down` followed by `up` with the flags you
want.

Every diagnostic the harness prints goes to stderr, and stdout carries only a
command's own data. A refusal is therefore invisible to a caller capturing
stdout alone: read verdicts with `2>&1`.

## Self-healing

`up` and the exec-ish commands absorb the environmental flakes we used to
debug by hand:

- **Container DNS**: if external names don't resolve inside the stack
  (a rootless-podman classic), `up` appends a public nameserver to the web
  container's resolv.conf and warns; if even raw-IP egress is broken it
  prints a host-side diagnosis ladder instead of letting composer time out.
- **Stale bind mounts**: a long-lived container that starts failing every
  exec with "chdir to cwd" / "container breakout detected" (podman after
  heavy git churn) is restarted automatically and the command retried.
- **Registry flakes**: `up` pulls the images it is missing three times with
  a growing pause before giving up, and a "denied"/rate-limit refusal doesn't
  kill it when all needed images already exist locally.
- **Package host flakes**: the composer install inside the container gets
  the same three tries, so a package host that answers 504 for a minute
  costs a minute, not the run.
- **Honest exit codes**: `up` verifies db/web/browser are actually running
  and healthy and fails loudly (with `compose ps` output) if not.

## Composer's download cache

Composer's cache lives in a named volume per env, so a `down` followed by
`up` reinstalls without downloading again. Set `E107_COMPOSER_CACHE` to an
absolute host directory to bind that instead; CI does, wrapped in
`actions/cache`, so a warm run installs from lock without a single request
to a package host. `down --volumes` leaves a bound directory alone. Local
users have no reason to set it.

## Working in a worktree

Every command acts on the worktree the script itself lives in, worked out from
its own path. Your working directory is never consulted, so
`/path/to/tree/e107_tests/bin/e107-tests up` drives that tree from anywhere and
a caller with no stable working directory needs nothing else. To reach a
different tree, name it: `e107-tests --worktree <path> <cmd>` hands over to the
harness shipped in that tree, since the copies drift between branches.

The local deployer (this harness) serves e107 from the app path itself; each
`run` gives every test file a sandbox over it (below). Only deploy-based suites
(sftp) isolate the source in a disposable `git worktree`, and only when git
actually works in the app path.

For worktrees that predate the harness (old release tags), graft it in:

```sh
git worktree add /tmp/e107-v2.3.0 v2.3.0
e107_tests/bin/e107-tests graft /tmp/e107-v2.3.0
/tmp/e107-v2.3.0/e107_tests/bin/e107-tests up --php 7.0 --install-site
```

## Common operations

```sh
# Inspect
e107-tests status                  # docker compose ps
e107-tests logs web                # recent Apache logs (-f to follow)
e107-tests logs db                 # recent MariaDB logs
e107-tests list                    # all harness envs, all worktrees

# Interact
e107-tests shell                   # bash inside web container
e107-tests db-shell                # DB client in db container
e107-tests sql "SELECT * FROM e107_user"
e107-tests sql < dump.sql
e107-tests exec php -i             # one-shot PHP CLI command

# CI reproduction
e107-tests ci-unit                 # CI's exact unit command

# Coverage, on demand
e107-tests up --xdebug             # coverage-capable image
e107-tests run unit --coverage --coverage-html

# Reset only the DB and the installed site's app state, keep the stack
e107-tests reset

# Wipe what an install left in the host worktree (see note below)
e107-tests clean

# Tear down everything for this combo
e107-tests down

# Remove caches of downed envs, stacks of deleted worktrees
e107-tests gc --dry-run
e107-tests gc --worktrees-gone
```

## Sandboxes: how `run` isolates the suites

`e107-tests run <suite> [--jobs N]` runs the suite inside the web container
through `lib/sandbox/run.php`, on N workers at once. N defaults to the
container's CPU count, at most the 16 sandboxes the stack names (`sb1.web.test` to
`sb16.web.test`), and at most 4 for the WebDriver suite: beyond that its browser
sessions finish no sooner, and now and then one fails to start. Each test file
(for the unit suite, each batch of files) gets:

- a **sandbox**: a kernel overlay of the worktree with an empty tmpfs upper
  layer, mounted where Apache serves `sbN.web.test` (`docker/apache-vhost.conf`).
  The acceptance and WebDriver suites point at that URL and write their
  fixtures into the overlay; the unit suite runs in a mount namespace with the
  overlay at `/var/www/html`, so paths are the worktree's own. The tests never
  write to the worktree; the runner itself writes only Codeception's generated
  actor classes, once per run, and its results under `tests/_output/`. Apache
  serves the worktree itself, outside every sandbox, by every other name the
  stack answers to (`web`, `localhost`, `127.0.0.1`), and refuses it while a
  run lasts (see the network boundary), so a test reaches its site only by the
  suite's URL, or through a server it starts itself.
- a **database** of its own on the env's server, copied ahead of need from a
  template built once per run: the site the `@group site-template` test
  installs, for acceptance (whose sandboxes also start from the files that
  install wrote), and the dump, for the others. Used ones are dropped in the
  background.

After every test the sandbox's upper layer is listed. Anything there other
than the site folder the harness's configs pin (`000000test` under
`e107_system/` and `e107_media/`, or the folder e107 names after the
sandbox's database for an install that pins none), `e107_config.php`, the
installer's files and what the test's fixtures wrote is reported against the
test and fails the run, with new paths, modified worktree files and deleted
worktree files listed separately. A leak the app makes into the tree is
therefore a failure to fix in the app, not something to sweep up after.

A path after the suite, relative to `e107_tests/` or to the suite's own folder,
narrows the run to the tests there. A plugin keeps its tests in
`e107_plugins/<plugin>/tests/<suite>/`, and only a path that leads there runs
them:

```sh
e107-tests run unit ../e107_plugins/_blank/tests/unit
e107-tests run acceptance ../e107_plugins/<plugin>
```

Codecept lists tests from the suite's own folder only, so each of a plugin's
files runs in a process of its own. The unit suite on one worker, as
`--coverage` has it, runs a plugin in one process instead, with one coverage
report per plugin. A run that selects no test at all, by path, `:test`
filter, group or `-g failed`, says so and fails with status 5; of several suites
run together, one may have none.

Workers take files from a queue ordered by how long each took last time
(`tests/_output/timings/<suite>.json`; file size until then). Each finished
file prints its output as one block. Its process's output directory (report,
screenshots, `--html`, coverage) is kept under `tests/_output/<suite>/<file>/`
(`batch-N` for the unit suite) when it failed or holds anything the runner does
not read itself, and is `tests/_output/<suite>/` itself when one process ran
the whole selection, as `--coverage` makes it. The run's merged JUnit report is
`tests/_output/<suite>/report.xml`, and the tests that failed or left their
sandbox changed are listed in `tests/_output/<suite>/failed` for
`run <suite> -g failed`, which runs only the tests that list names; as on
Codeception's own, a test that only ended on a warning is not on it. A tree
older than the sandboxes (see `graft`), whose suites do not enable
`Extension\SandboxGuard`, has each suite run whole, in one process and one
sandbox, as Codeception orders it. One run per env at a time; a second waits.
Two envs of one worktree share `tests/_output/<suite>/`, so run one suite at a
time per worktree still. `--jobs 1` gives the single-process output Codeception
prints for the unit suite, and `ci-unit` uses it.

The web container needs `CAP_SYS_ADMIN` to mount, and on Docker
`apparmor=unconfined`, whose default profile denies mount. The host needs
Linux 6.6 or later, the first to keep the user extended attributes an
overlay mounted with `userxattr` writes to its tmpfs upper layer, or a
distribution's kernel that has them backported. `run` first mounts an overlay
and removes a directory of its lower layer through it, which takes them, and
refuses to run if either fails, naming the kernel. Inside an overlay a PHP
`rename()` of a directory that comes from the worktree fails with `EXDEV`, as
it does on any host where the two paths sit on different file systems. OPcache
keeps each sandbox's copy of a script apart (scripts are cached by path), and
checks timestamps on every request, so a fixture must not carry over the size
and mtime of the file it replaces.

`up --install-site` still installs into the worktree itself, for browsing;
`e107-tests clean` removes what that leaves.

## The network boundary

For as long as `run` lasts, nothing a suite does reaches the Internet, nor the
worktree's own site. Rules in the web container (nftables) send every name
lookup, and every connection and datagram that would leave the stack, to a
recorder there (`lib/sandbox/Boundary.php`). The recorder answers a lookup over
UDP, as every client in the stack makes them, of one of the stack's own names
(the database's, the browser's, `web`, and each sandbox's `sbN` and `sbN.web.test`)
with the addresses that name had when the run started, and a lookup of no name
at all, the root, with none. Anything else it refuses the quickest way its
protocol allows (an HTTP 503, a TLS `handshake_failure` alert, an SMTP 554
greeting, a REFUSED answer to a name lookup, otherwise a closed connection),
and writes down where it was going. A name outside the stack therefore never
resolves during a run, declared or not, whichever way the host's Docker or
podman forwards lookups. The web container has no search domain, so a lookup
asks for the name e107 gave and no other. The browser resolves its sandbox's
name as usual and every other name to the same recorder, so a script, font or
image a page loads from elsewhere is refused and recorded too. What stays
inside: loopback, and the networks the container reaches directly (the stack's
own, which holds the database, the browser and every `sbN.web.test`). The rules go
up when the run starts and down when it ends, however it ends, so `up`,
composer and `graft` reach the Internet as before. They need `CAP_NET_ADMIN` in
the web container, which `up` gives it, and an env from before them needs `up`
again.

While the rules are up, Apache serves the sandboxes alone
(`docker/apache-vhost.conf`). A request for the worktree's own site, by any
name but a sandbox's (`web`, `localhost`, `127.0.0.1`), gets a 403 and is
written down, and so is any other request Apache would serve from outside a
sandbox. Between runs the worktree is served as before, for `up --install-site`
and a browser on the env's published port; a request from that browser during a
run is refused too, and fails the run.

An attempt to reach past the stack fails the run unless the test running at the
time declared it:

```php
$I->expectOutboundRequest('e107.org');           // a Cest
$this->tester->expectOutboundRequest('e107.org'); // a unit test
```

The host is what the attempt carried: the name a lookup asked for, the HTTP
`Host`, the TLS server name, or the address it went to when it carried none of
these. A request for the worktree's own site fails the run whatever its test
declared.
A declared attempt is still refused, so the test sees what a site with
no route to that host sees, and a declaration permits without demanding:
whether a test makes an attempt can depend on what e107 cached before it. A
test answers for what happens from its start until the next test on its worker
starts, so a page it left open in the browser is still its own. With several
workers, an attempt counts as declared if any test running at that moment
declared its host; with one, only its own test's declaration counts.

When a run fails on an attempt, its summary lists each one with its protocol,
host, port where known, the request line of an HTTP request, and who made it:
`www-data` is e107 serving a request, `root` the test process itself, and
`the browser` a page; a request for the worktree's own site gives the address
it came from. With one worker it also names the test. With more, the
tests that were running at the time are put on the failed list, and

```sh
e107-tests run <suite> --jobs 1 -g failed
```

runs them again one at a time, which names the test behind each attempt. If
e107 is meant to make that attempt there, declare it in the test; if not,
find out what made it, and if it is e107 reaching a host nobody has listed,
add the host to `tests/_data/outbound-endpoints.yml`, the inventory of every
endpoint e107 contacts (#5687).

## Agent ergonomics

- The project name is `e107-<8-char-hash-of-worktree-path>-php<ver>-<db>`,
  so two agents working in different worktrees never collide on container
  names, networks, volumes, or ports.
- All host ports are picked by Docker (`127.0.0.1::80`, `127.0.0.1::3306`).
  `e107-tests urls` is the canonical way to discover them.
- An agent that re-opens a worktree can run `e107-tests urls` to recover
  where it left off; the active env is rediscovered from Docker labels and
  the `config.docker.yml` marker, with no flags to re-pass.

## Self-contained mode

The Dockerfile has two stages. `e107-tests` and CI build the `harness` stage
described above. The default stage, `scanner`, builds an image that needs
nothing else: the checkout is copied to `/src`, a MariaDB server is bundled,
and the site is installed while the image is built, by e107's own unattended
installer, with every bundled plugin. It then runs with no network at all,
which is how automated security scanners such as Anthropic's OSS Scanner run
e107.

The PHP and MariaDB versions are the Dockerfile's `ARG` defaults, chosen as
the oldest PHP e107's installer accepts and a MariaDB release whose generic
Linux build runs on that PHP image. Override them with `--build-arg`; a
different `MARIADB_VERSION` needs the `MARIADB_SHA256` MariaDB publishes
beside it.

```sh
# From the repository root
docker build -f e107_tests/docker/Dockerfile -t e107-self-contained .
docker run --rm -it --network none e107-self-contained bash

# Inside: there is no init system, so start the database and Apache first.
# Safe to run again; e107-stop stops both.
e107-start
curl -s http://127.0.0.1/ | head
```

- **The site** is `/src`, served at `http://127.0.0.1/` and
  `http://localhost/`, and over HTTPS with a self-signed certificate. Apache
  serves the checkout itself, so an edit in `/src` shows on the next request.
- **Accounts:**
  - `admin` / `x107`: the main administrator;
  - `editor` / `editor`: an administrator with the Pages permission only;
  - `member` / `member`: a member with no admin rights.
- **Form posts from curl.** On a loopback address e107 expects the browser's
  `Sec-Fetch-Site` header rather than a token, as it would from a browser on a
  trustworthy origin. Send `-H 'Sec-Fetch-Site: same-origin'` and keep a
  cookie jar; the `smoke-test.sh` admin sign-in is a worked example.
- **Database:** `mariadb` as root over the socket, or the site's own account,
  `e107` / `e107`, on `127.0.0.1`. The site's database is `e107`; the unit
  suite gets `e107_test`.
- **Mail** never leaves the container: each message PHP sends is a file in
  `/var/mail/e107/`.
- **Logs:** PHP errors are logged, not shown, as on a production host, to
  `/var/log/apache2/error.log`. The database logs to `/var/log/mysql/error.log`.
- **Scheduled tasks:** `php /src/cron.php token=<token>`, or
  `curl 'http://127.0.0.1/cron.php?token=<token>'`. As on any new site, the
  token (the `e_cron_pwd` preference) is created the first time an
  administrator opens Admin > Schedule Tasks, whose Setup tab then shows it.
- **Unit tests:** `e107-unit` runs `codecept run unit` with its arguments, so
  `e107-unit tests/unit/UserHandlerTest.php` runs one file. It runs on a copy
  of `/src` taken at each call, because the suite rewrites the
  `e107_config.php` of the tree it tests. Its dependencies were installed
  when the image was built, as `e107-tests` installs them. For the whole
  suite on an older PHP, pass the `--skip-group` options the unit workflow
  passes for that PHP: some tests load tooling it cannot parse.
- `docker run` without a command starts the database and Apache in the
  foreground, through the same entrypoint as the harness.

The build ends with a smoke test (`smoke-test.sh`): the login page, the
refusal of `e107_system/`, an admin sign-in and one unit test file. A failed
check prints a warning and does not fail the build.

## Files

- `Dockerfile`: PHP + Apache + extensions, built once per `(PHP, xdebug)`
  combo and per state of the files here, the compose files and the docs aside.
  Its `harness` stage is the test stack's web image; its default `scanner`
  stage is the self-contained image. Both are built from the repository root,
  and `Dockerfile.dockerignore` keeps local state and heavy test output out
  of that context.
- `composer-install.sh`: installs the suite's dependencies from the first
  committed lock the PHP in use can take; see "One lock per PHP range".
- `e107-start.sh`, `e107-stop.sh`, `e107-unit.sh`, `sendmail.sh`,
  `mariadb.cnf`: the self-contained image's commands and configuration.
- `install-site.sh`, `install-site.php`, `smoke-test.sh`: the self-contained
  image's build-time install and its check.
- `render-config.sh`: renders an `e107_config.php` from the suite's template,
  for `up --install-site` and the self-contained image alike.
- `debian-archive.sh`: moves apt to `archive.debian.org` once the image's
  Debian release is served there; see "Legacy PHP".
- `compose.yml`: the db + web + browser services, parameterised by env,
  plus the `e107.tests.*` labels that serve as the harness's state store.
- `browser.Dockerfile`: the browser service's headless shell and chromedriver.
- `compose.start-interval.yml`: probes a starting service every second;
  `e107-tests` adds it on Docker Engine 25 and later.
- `../composer.lock`, `../composer.php<floor>.lock`: one dependency lock per
  PHP range; see "One lock per PHP range".
- `entrypoint.sh`: waits for DB, fixes ownership on the bind mount.
- `apache-vhost.conf` / `php-overrides.ini`: sensible test defaults.
