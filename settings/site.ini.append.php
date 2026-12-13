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

//[RegionalSettings]
//TranslationExtensions[]=sevenx_digg

*/ ?>

