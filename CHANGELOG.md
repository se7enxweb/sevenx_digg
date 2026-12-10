Changelog
=========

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
