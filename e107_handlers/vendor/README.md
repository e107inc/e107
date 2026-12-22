# e107 v2 Core Dependencies

## Interfacing with Dependencies

The public interfaces in `./e107_handlers/vendor/` are not considered stable.

Plugins **should not** call code inside `./e107_handlers/vendor/` directly.
They **should** only use interfaces (handlers) provided by the e107 framework in `./e107_handlers/`.

## Compatibility Note

e107 has historically bundled the full source code of external dependencies in the core repository.
Some code, particularly syncing from the GitHub remote, expects dependencies to be included in the core source.

This behavior will be maintained until all existing code depending on the behavior is updated to support resolving dependencies with Composer.

### Transition Plan

|e107 Version|Dependency Location|Managed with Composer?|Dependencies Copied in Core Repository?|Behavior Change|
|---|---|---|---|---|
|`<2.3`|`./e107_handlers/`|No|Yes|Legacy behavior|
|`^2.3`|`./e107_handlers/vendor/`|Yes|Yes|Dependencies begin moving to be managed by Composer.  Dependencies target the lowest version of PHP supported by e107 (`config.platform.php` option in `./composer.json`).  Where no release of a dependency both runs on that floor and is free of security advisories, the modern release is taken.  Every re-vendor is then passed through the downgrade tooling in `e107_tests/_tools/rector`, which rewrites it for that floor and for what newer PHP releases deprecate.|
|`^3`|`./e107_handlers/vendor/`|Yes|No|All dependency code is deleted from the core repository's `./e107_handlers/vendor/` folder.  The e107 installer runs `composer install` at the beginning of the install process.  The e107 self-updater runs `composer install` after deploying the desired e107 version.  Only e107 releases may have dependencies bundled in the release package for offline/Intranet/firewalled installations.


## Local Changes

Some vendored files carry changes of e107's own that upstream does not have.
Re-vendoring a package replaces them with upstream's copies, and the test named for each change fails until the change is carried over or upstream has made it.

- `hybridauth/hybridauth/src/Thirdparty/OpenID/LightOpenID.php`:
  - discovery reads the headers and the body of the response a redirect ends at;
  - a returning assertion is refused when discovery moves its claimed identifier, finds an endpoint or a local identifier other than the ones the assertion names, or the assertion does not sign its identifiers;
  - the curl transport no longer turns off the check of a server's TLS certificate;
  - the server that vouched for a returning assertion can be read as `server`.
- `hybridauth/hybridauth/src/Adapter/OpenID.php`: a returning assertion is refused unless it comes from the server that the provider's own `openid_identifier` leads to.
- `hybridauth/hybridauth/src/Provider/Steam.php`: a returning assertion is refused, before anything is fetched for it, unless it names one Steam identity and Steam's own endpoint.

Each is tested in `e107_tests/tests/unit/HybridauthOpenIDTest.php`.
