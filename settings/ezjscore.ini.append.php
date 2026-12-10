<?php /* #?ini charset="utf-8"?

# The AJAX vote: ezjscore/call/digg::vote (POST, the story's vote form) and digg::state::<object id>.
# No Functions[] list: a vote follows the rules of the form post to contextual/action (read access to the story,
# collect.ini CollectAnonymousData), checked by DiggVoteService. The user still needs the ezjscore/call policy;
# a visitor without it gets a 403 and the JavaScript posts the form as before.
[ezjscServer_digg]
Class=ezjscServerFunctionsDigg

*/ ?>
