# Captchala — MediaWiki extension

Privacy-friendly anti-bot CAPTCHA powered by [CaptchaLa](https://captcha.la/),
shipped as a [ConfirmEdit](https://www.mediawiki.org/wiki/Extension:ConfirmEdit)
driver. Drop-in replacement for the existing your existing CAPTCHA
ConfirmEdit drivers.

- Source: <https://gerrit.wikimedia.org/r/admin/repos/mediawiki/extensions/Captchala>
- Extension page: <https://www.mediawiki.org/wiki/Extension:Captchala>
- Dashboard: <https://dash.captcha.la/>
- License: GPL-2.0-or-later
- Requires: MediaWiki 1.43+ (tested on 1.46), ConfirmEdit 1.6+

## Install

### Via the ExtensionDistributor (recommended)

1. Visit
   <https://www.mediawiki.org/wiki/Special:ExtensionDistributor/Captchala>
   and download the tarball matching your MediaWiki branch.
2. Extract under `extensions/Captchala/`.
3. Install the bundled SDK:

   ```bash
   cd extensions/Captchala
   composer install --no-dev --optimize-autoloader
   ```

4. Make sure ConfirmEdit is loaded, then enable Captchala in `LocalSettings.php`:

   ```php
   wfLoadExtension( 'ConfirmEdit' );
   wfLoadExtension( 'Captchala' );

   // Pin Captchala as the active driver (optional — the extension
   // sets this on first load if no other driver claimed it).
   $wgCaptchaClass = 'MediaWiki\\Extension\\Captchala\\Captchala';

   // Required credentials, from https://dash.captcha.la/
   $wgCaptchalaAppKey    = 'app_xxxxxxxxxxxxxxxx';
   $wgCaptchalaAppSecret = 'sec_xxxxxxxxxxxxxxxx';
   ```

5. Run `php maintenance/update.php`.

### Via Composer (advanced — for sites managing extensions through Composer)

```bash
composer require captchala/mediawiki:^1.0
```

…then add the same `wfLoadExtension( 'Captchala' )` line as above.

## Configuration

| Setting                       | Default                                                | Description |
|-------------------------------|--------------------------------------------------------|-------------|
| `$wgCaptchalaAppKey`          | `''`                                                   | App Key from the dashboard. **Required**. |
| `$wgCaptchalaAppSecret`       | `''`                                                   | App Secret. Server-side only. **Required**. |
| `$wgCaptchalaProduct`         | `'bind'`                                               | Widget mode: `popup` / `float` / `embed` / `bind`. |
| `$wgCaptchalaLang`            | `'auto'`                                               | BCP-47 language tag, or `auto` to follow the visitor. |
| `$wgCaptchalaTriggers`        | `['createaccount','edit','addurl','sendemail']`        | Which ConfirmEdit triggers to gate. |
| `$wgCaptchalaSkipUserGroups`  | `['sysop','autoconfirmed']`                            | Trusted groups bypass the challenge. |

Captchala honours ConfirmEdit's `$wgCaptchaTriggers` array — entries you set
there take precedence over `$wgCaptchalaTriggers`. Use the latter only if you
want a single-flag toggle separate from any other ConfirmEdit driver you have
loaded.

## Trigger → action mapping

CaptchaLa's per-action policy gate expects a canonical action name. The
extension maps ConfirmEdit's MediaWiki triggers as follows:

| ConfirmEdit trigger / context   | CaptchaLa action |
|---------------------------------|------------------|
| Special:CreateAccount           | `register`       |
| Special:UserLogin (`badlogin`)  | `login`          |
| `action=edit`                   | `comment`        |
| `action=submit` (new page)      | `comment`        |
| `addurl` (external link added)  | `comment`        |
| Special:EmailUser               | `contact_form`   |
| (any other trigger)             | `generic_form`   |

Wiki edits map to `comment` because editorial-quality, anti-spam intent is
identical to a comment-stream action — both are open-ended user-generated
content that requires moderation triage.

## How it works

1. On any gated form (account creation, page edits, edits adding external
   links, the email-user special page, login after failed attempts), the
   extension issues a one-time server token for the form's action and
   renders the CaptchaLa widget with a hidden `captchala_token` field. On
   the edit form the widget is bound to **Save** (Preview / Show changes
   are not challenged).
2. The visitor passes the challenge; the widget writes the pass token into
   `captchala_token` and submits the form.
3. ConfirmEdit asks the driver to check the captcha; the extension
   validates the pass token once on your server through the official PHP
   SDK. Nothing is stored in the wiki database.

The settings hold the keys, widget mode, language, triggers and trusted groups.

## Trust groups

Members of any group listed in `$wgCaptchalaSkipUserGroups` (default
`sysop`, `autoconfirmed`) skip the challenge entirely, matching ConfirmEdit's
own `$wgCaptchaTriggersOnNamespace` / `$wgGroupPermissions['*']['skipcaptcha']`
conventions.

## Logs

All decisions are logged to the `captchala` channel via
`LoggerFactory::getInstance('captchala')`. Sample LocalSettings.php
to surface them in your debug log:

```php
$wgDebugLogGroups['captchala'] = "$IP/cache/captchala.log";
```

## Building a release ZIP

```bash
./build.sh
# → release/mediawiki-1.0.0.zip
```

The ZIP is shaped to extract cleanly into `extensions/Captchala/` on a stock
MediaWiki tree.

## Reporting issues

- Email: <supply@captcha.la>
- Phabricator: <https://phabricator.wikimedia.org/tag/mediawiki-extensions-captchala/>
- Gerrit: <https://gerrit.wikimedia.org/r/admin/repos/mediawiki/extensions/Captchala>
