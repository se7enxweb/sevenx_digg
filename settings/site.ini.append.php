<?php /* #?ini charset="utf8"?

[TemplateSettings]
ExtensionAutoloadPath[]=sevenx_digg

# Story moderation: the report form's target and the moderation mail's confirmation page decide themselves who
# may do what (a member reports; diggmoderation/act for an operation), so they need no policy to be opened.
[RoleSettings]
PolicyOmitList[]=diggmoderation/report
PolicyOmitList[]=diggmoderation/confirm

# The CDN edge cache of anonymous pages and its purge spool (sevenx_digg.ini [EdgeCacheSettings]; idle while disabled)
[Event]
Listeners[]=response/preoutput@DiggEdgeCache::preOutput
Listeners[]=content/cache@DiggEdgeCache::contentCache
Listeners[]=content/cache/all@DiggEdgeCache::contentCacheAll

# Login names of at most 34 characters (digg.one). Was a change in sevenx_digg's copy of the kernel's eZUser;
# the kernel's own eZUser::validateLoginName() applies these rules.
[UserSettings]
UserNameValidationRegex[sevenx_digg_length]=/^.{35,}$/s
UserNameValidationErrorText[sevenx_digg_length]=User login name is too long. Less than 33 characters in length.

//[RegionalSettings]
//TranslationExtensions[]=sevenx_digg

*/ ?>

