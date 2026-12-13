Changelog
=========

1.1.14
------

* Removed: The kernel overrides of eZInformationCollection and eZUser. Each carried one digg.one change, now in the
  extension's own code:
  - the login name limit of 34 characters is the kernel's own rule list, in settings/site.ini.append.php
    ([UserSettings] UserNameValidationRegex[sevenx_digg_length]), which eZUser::validateLoginName() applies;
  - the return address a collect form posts under the redirect attribute's name is taken by DiggInfoCollection::redirectURL()
    (the extension's collect views contextual/collectinformation and contextual/collectdigginformation), only when it is
    a path on this site (one leading slash, no line breaks), as the copy did.
  With kernel overrides allowed, those copies lacked methods the 6.0.15 kernel calls, and they had to be carried
  onto every kernel release.
* Kept: The kernel override of eZContentObjectTreeNode (URL alias name of the content root when PathPrefix has more than
  one segment). It matches the current kernel apart from that change; no kernel extension point covers it yet.
* Updated: Version 1.1.14 in ezinfo.php and extension.xml.

1.1.13
------

* Updated: The edge cache of anonymous pages sends only the CDN's own header (CDNHeader,
  `Cloudflare-CDN-Cache-Control: max-age=<MaxAge>, stale-while-revalidate=<StaleWhileRevalidate>`) and keeps the
  kernel's `Cache-Control`. 1.1.12 also sent `Cache-Control: public, max-age=60`: Exponential Velocity's response cache
  stored such a page and answered it even to a voter with a session cookie, browsers kept it, and a vote purges
  neither, so with [EdgeCacheSettings] enabled the voter and every visitor saw the count from before the vote. Only
  without a CDNHeader is `Cache-Control: public` still sent.

1.1.12
------

* Added: A short shared cache of anonymous pages at a CDN edge (Cloudflare), off by default (sevenx_digg.ini
  [EdgeCacheSettings] Enabled). Enabled, a GET or HEAD without a query string from a visitor without any session or
  sign-in cookie, answered 200 without a cookie and not marked private or no-store, goes out with
  `Cache-Control: public, max-age=60` and `Cloudflare-CDN-Cache-Control: max-age=60, stale-while-revalidate=60`
  (DiggEdgeCache, on response/preoutput). Votes are never cached or blocked: they are POSTs, and a voter's page
  carries their session cookie. Paths of NeverCachePaths[] (sign-in, vote, edit, ajax ...) keep the kernel's headers.
* Added: The purge spool of the edge cache: every vote and moderation action (the pages of the LiteSpeed purge), and
  every publish or comment (content/cache: the changed nodes, the front page and LiteSpeedPurgePaths[]) appends the
  changed pages to PurgeSpoolFile; xsh network:cloudflare:purge:watch purges them at Cloudflare in one request,
  repeats dropped. A cleared view cache (content/cache/all) queues the whole site.

1.1.11
------

* Updated: The kernel override of eZUser follows Exponential main c541957969 with the sign-out fix of Exponential pull
  request 575: the sign-out (eZUser::logoutCurrent()) answers Clear-Site-Data: "cache" and removes the is_logged_in
  cookie, so a browser no longer shows its stored signed-in page after a sign-out when a front cache (Cloudflare,
  enterngx) answers its revalidation with 304. The one digg.one change (login names of at most 34 characters) is kept
  as before. eZContentObjectTreeNode and eZInformationCollection are unchanged: the kernel has not changed them since
  6ed54ff4f9.

1.1.10
------

* Updated: The kernel overrides of eZContentObjectTreeNode and eZUser follow Exponential main 6ed54ff4f9, with the
  per-request cache of node, main node, parent and user rows (Exponential pull request 567) and the kernel fixes
  since main d0a08ed09e; the one digg.one change in each is kept as before.

1.1.9
-----

* Added: PostgreSQL table definitions, `sql/postgresql/digginfocollection-schema.sql` and
  `sql/postgresql/diggmoderation-schema.sql`: the statements the kernel's eZDbSchema generates from the MySQL files,
  each runnable again; `tests/postgresql-schema.php` checks them on a test database.
* Fixed: The kernel override of eZUser matches the login and e-mail address at sign-in without regard to case on
  PostgreSQL and the other case-sensitive engines (eZUser::loginMatchSQL(), as Exponential pull request 562).
* Fixed: The MySQL vote schema loads on MariaDB (no MySQL 8 collation); a class attribute is read by its id as a
  number.

1.1.8
-----

* Updated: The kernel overrides of eZContentObjectTreeNode and eZUser follow Exponential main f3ab7a3a27 (the
  three-way merge digg.one runs), so installing the extension no longer takes them back to an older kernel.
* Updated: The vote box hides its options with the hidden attribute in place of an inline style.
* Updated: The diggs and results pages (contextual/diggcollectedinfo, contextual/collectedinfo) link back to their
  story in the path, followed by "Diggs" or "Results".
* Updated: After a vote or a moderation action the LiteSpeed purge also covers the site's listing pages and tags;
  moderation mails name the site by its host in the subject.

1.1.7
-----

* Added: Story moderation. Members report a story with one reason (`diggmoderation/report`, form
  `design:diggmoderation/form.tpl` with the form token); one report per member and story, kept in
  `digg_moderation_report`, apart from the votes. The old form posted the reason from outside the form, so no
  report was ever stored.
* Added: At 4 reports from different members (`diggmoderation.ini [ModerationSettings] Threshold`) the reason with
  most reports acts as configured per reason: move (spam to the ads category), hide, demote or flag, through the
  kernel's content operations; a moderator can revert it.
* Added: An HTML mail with a plain-text part to the moderator for every action and the first report on a story:
  the story card, the reports per reason as bars, and signed one-time links (HMAC, expiry) to a confirmation page:
  Revert, Move to category, Hide, Unhide, Delete (to trash), Disable submitter, Open in admin. A link changes
  nothing by itself; the confirmation needs a signed-in moderator (`diggmoderation/act`).
* Added: The admin view `diggmoderation/list`: actions, reports, revert and change.
* Added: Tests of the moderation rules and links without kernel or database.
* Updated: After a vote, the LiteSpeed purge also covers the site's listing pages and tags
  (`sevenx_digg.ini [VoteSettings] LiteSpeedPurgePaths[]`, `LiteSpeedPurgeTags[]`, empty in the package), so
  /stories, /all/upcoming and the like no longer show an old count for up to 10 minutes. A moderation action
  purges the same set, plus the story's old address after a move.

1.1.6
-----

* Updated: The kernel overrides of eZContentObjectTreeNode and eZUser follow Exponential main d0a08ed09e (the
  three-way merge digg.one runs), so installing the extension no longer takes them back to main 3e522e71c5.

1.1.5
-----

* Added: Voting without a page reload: `javascript/digg_vote.js` sends a click on "digg it" or "undigg" to
  ezjscore (`digg::vote`, `ezjscServerFunctionsDigg`), changes the count and the link in place and shows a short
  notice (`role="status"`). Without JavaScript, or when the call fails, the form is posted as before.
* Added: `digg::state::<object id>`, the count and the reader's vote state.
* Updated: One vote service (`DiggVoteService`) for the form post and the AJAX vote: the same checks, the same
  storing and the same cache clearing in both.
* Updated: After a vote, `X-LiteSpeed-Purge` names the pages that show it (the story, its parents, the front page,
  the votes page, the member pages), so a LiteSpeed page cache no longer shows the old count for up to an hour
  (`[VoteSettings] LiteSpeedPurge`).
* Updated: The node ids of a site's front page and categories node and the "undigg" link's address are settings
  (`sevenx_digg.ini [VoteSettings]`), no longer written into the vote form.
* Added: The `dugg` template operator, the vote attribute class `DiggInfoCollectionAttribute`, the schema of the
  vote tables, the result template of the vote attribute and the `digg` module with its admin views, which had
  only been on digg.one.
* Added: Tests without kernel or database (`php tests/run.php`), run by CI.

1.1.4
-----

* Fixed: The "digg it" link works again for visitors who are not signed in.
* Added: The digg vote form of the collect template as it runs on digg.one.
