7x Digg
======================

This extension is a simple eZ Publish Platform (Legacy) kernel datatype (based on ezoption default datatype) to provide a simple feature it allows for the default options required for boolean voting using the eZ Publish core Information Collection System where everything is created upon content node creation and then voting can begin. Very Flexible Implementation!

With this kernel datatype override installed and enabled you can finally use this as a object attribute for displaying a vote and vote count features on the webpage.

This is helpful and useful for distinguishing website from others with just the default information collection system as the engine. More features planned.


Version
=======

* The current version of 7x Digg is 1.0.1

* Last Major update: September 25, 2024


Copyright
=========

* 7x Digg is copyright 1999 - 2024 7x and eZ Systems AS

* See: [COPYRIGHT.md](COPYRIGHT.md) for more information on the terms of the copyright and license


License
=======

7x Digg is licensed under the GNU General Public License.

The complete license agreement is included in the [LICENSE](LICENSE.md) file.

7x Digg is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License or at your
option a later version.

7x Digg is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

The GNU GPL gives you the right to use, modify and redistribute
7x Digg under certain conditions. The GNU GPL license
is distributed with the software, see the file LICENSE.

It is also available at [http://www.gnu.org/licenses/gpl.txt](http://www.gnu.org/licenses/gpl.txt)

You should have received a copy of the GNU General Public License
along with 7x Digg in LICENSE.

If not, see [http://www.gnu.org/licenses/](http://www.gnu.org/licenses/).

Using 7x Digg under the terms of the GNU GPL is free (as in freedom).

For more information or questions please contact: license@se7enx.com


Requirements
============

The following requirements exists for using 7x Digg extension:


### eZ Publish version

* Make sure you use eZ Publish version 5.x (required) or higher.

* Designed and tested with eZ Publish Legacy 5.99alpha1


### PHP version

* Make sure you have PHP 8.x or higher.


Features
========

This solution provides the following features:

* Kernel Datatype Class Override Class: eZDiggBoxOption


### Dependencies

* This solution depends on eZ Publish Legacy only and does not require class override feature of eZ Publish.


Installation
============

### Bundle Installation via Composer

Run the following command from your project root to install the bundle:

    bash$ composer require se7enxweb/sevenx_digg dev-main;


### Extension Activation

Optional. Activate this extension by adding the following to your `settings/override/site.ini.append.php`:

    [ExtensionSettings]
    # <snip existing active extensions list />
    ActiveExtensions[]=sevenx_digg


Note: Kernel datatype class is enabled by extension ini settings automatically.


### Clear the caches

Optional. Clear eZ Publish Platform / eZ Publish Legacy caches (Required).

    php ./bin/php/ezcache.php --clear-all;


Usage
=====

The solution is configured to work virtually by default once properly installed.

Note: Once installed. Clear caches and add the datatype to a article, product, forum thread, poll, comment or other like minded class definition as a object attribute. Use "Digg SE" from admin class editor drop down.

The vote tables: `sql/digginfocollection-schema.sql` (MySQL/MariaDB) or `sql/postgresql/digginfocollection-schema.sql`
(PostgreSQL). The PostgreSQL files are the statements the kernel's eZDbSchema generates from the MySQL ones; every
statement can run again. `DIGG_TEST_PGSQL='{...}' php tests/postgresql-schema.php` checks them on a test database.


Voting
======

Every story with the vote attribute shows the vote control of `content/datatype/collect/ezdiggboxoption.tpl`: the
count, a "digg it" or "undigg" link and a form that posts to `contextual/action`. One class decides about every
vote, `DiggVoteService` (`classes/diggvoteservice.php`): who may vote (read access to the story, collect.ini
`CollectAnonymousData`; visitors who are not signed in are told apart by their session), storing the vote (option 0
is a digg, option 1 an undigg) and making it visible (the story's view caches, the vote version the lists' cache
blocks are keyed on, the member pages, and a LiteSpeed page cache).

### Voting without a page reload (AJAX)

With JavaScript, `design/standard/javascript/digg_vote.js` (packed by ezjscore through design.ini
`FrontendJavaScriptList`) sends a click on "digg it" or "undigg" to ezjscore instead:

    POST <site>/ezjscore/call
    ezjscServer_function_arguments=digg::vote  + the vote form's own fields

The answer is `{"error_text": "", "content": {"ok": true, "status": "ok", "dugg": true, "count": 7, "message": "..."}}`.
The count and the link change in place, a short notice (`role="status"`) says what happened, and the control is
busy until the answer is there. `digg::state::<object id>` answers with the count and the reader's state without
voting. A vote is only taken from a POST, and a signed-in user's form token (ezformtoken) is sent along.

Whenever the call does not work (no JavaScript, an old browser, a network error, no `ezjscore/call` policy for the
user, an unexpected answer) the form is posted as before and the page reloads: voting never depends on JavaScript.
The style of the notice is in `design/standard/stylesheets/digg_vote.css` (design.ini `FrontendCSSFileList`);
a theme can set its custom properties (`--digg-vote-status-bg`, `--digg-vote-status-fg` ...).

### Story moderation

A story's full view includes `design:diggmoderation/form.tpl` (`{include uri='design:diggmoderation/form.tpl'
node=$node}`): a signed-in member reports the story with one reason (spam, off-topic, inappropriate, poor quality,
the options of the class's `moderation` attribute). The form posts to `diggmoderation/report` with the form token of
ezformtoken; visitors who are not signed in are asked to sign in. Reports are kept in `digg_moderation_report`, one
per member and story, apart from the votes; a member cannot report his own story.

When reports from `Threshold` (4) different members are open on a story, the reason with most reports (on a tie,
the one listed first in `ReasonList`) decides what happens, per `[Reason_<identifier>]`:

* `move`: the story moves under `MoveTargetNodeID` (spam to the ads category; it stays on every list),
* `hide`: the story is hidden until a moderator unhides it,
* `demote`: the story moves under `MoveTargetNodeID` when one is set, otherwise it is only flagged,
* `flag`: nothing changes; the moderator decides.

Every change goes through the kernel's content operations (move, hide, delete to the trash), so workflows, search
index and caches follow, and the list cache blocks and a LiteSpeed page cache are refreshed. While an action is in
force no further action is taken on the story.

The moderator (`[MailSettings] Receiver`, else site.ini `AdminEmail`) gets a mail for every action and for the first
report on a story: an HTML part with the story card (picture, title, category, submitter, the reports per reason as
bars, the action and its time) and a plain-text part. Its buttons (Revert, Move to category, Hide or Unhide,
Delete (to trash), Disable submitter, Open in admin) are signed links (HMAC-SHA256 under `[TokenSettings] Secret`,
action, node, operation, expiry, nonce). A link only opens a confirmation page, so a mail scanner that fetches links
changes nothing; the page's button posts the form, and the operation runs only for a signed-in user with the policy
`diggmoderation/act`, when the signature verifies, the link has not expired (`TTL`, 7 days) and was not used before
(each link works once). Without a secret the mail has no action links.

The admin view `diggmoderation/list` (policy `diggmoderation/act`) lists the actions with their reports and lets a
moderator revert or change them, and the stories with open reports below the threshold.

Install: create the tables with `sql/diggmoderation-schema.sql` (MySQL/MariaDB) or
`sql/postgresql/diggmoderation-schema.sql` (PostgreSQL), set the secret and the targets in
`settings/override/diggmoderation.ini.append.php`, regenerate the autoloads and clear the caches.

### Settings

`settings/sevenx_digg.ini`, `[VoteSettings]`; override per site in `settings/override/sevenx_digg.ini.append.php`:

* `FrontPageNodeID`, `CategoriesNodeID`: where a vote leads back to and where the count links (empty: no special
  node; a vote goes back to "/" and the count links to the story's votes page). digg.one: 707 and 687.
* `NoticeURL`: where the "undigg" link leads without JavaScript (empty: "#").
* `AjaxVote=enabled|disabled`: the AJAX vote.
* `LiteSpeedPurge=enabled|disabled`: after a vote, send `X-LiteSpeed-Purge` for the pages that show it.
* `LiteSpeedPurgePaths[]`: listing pages to purge as well after a vote or a moderation action (exact paths, e.g.
  `/stories`, `/all/upcoming`; LiteSpeed purges no query string and nothing below a path).
* `LiteSpeedPurgeTags[]`: tags to purge as well (`tag=<name>`), for pages whose responses carry `X-LiteSpeed-Tag`,
  such as listings with offsets.

`settings/diggmoderation.ini`: story moderation (`[ModerationSettings]` Threshold, ReasonList, ClassList;
`[MailSettings]` Receiver, FirstReportMail, SiteURL, AdminURL; `[TokenSettings]` Secret, TTL; one `[Reason_<id>]`
block per reason with Action and MoveTargetNodeID; `[MoveSettings]` CategoriesNodeID for the move choices). Override
per site in `settings/override/diggmoderation.ini.append.php`; the secret belongs only there.

After changing them clear the template cache as well (`ezini()` values are compiled into templates).

### Tests

`php tests/run.php` runs the tests that need neither the kernel nor a database (the vote service's option, purge
header and answer, the ezjscore function's request handling, the moderation threshold, majority reason and actions,
and the signing, expiry and single use of the moderation links); CI runs them on every PHP version.


Troubleshooting
===============

### Read the FAQ

Some problems are more common than others. The most common ones are listed in the the [doc/FAQ.md](doc/FAQ.md)


### Support

If you have find any problems not handled by this document or the FAQ you can contact Brookins Consulting through the support system: [http://brookinsconsulting.com/contact](http://brookinsconsulting.com/contact)

**Official status:** Official Community Project for Exponential 6. Usable with Exponential 6 after review; not yet in the App Store.
