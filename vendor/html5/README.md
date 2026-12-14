Bundled masterminds/html5 2.9.0, MIT licensed.
Source: https://github.com/Masterminds/html5-php
Commit: f5ac2c0b0a2eefca70b2ce32a5809992227e75a6
Changes: namespace prefixed DlbtdVendor to avoid conflicts with other plugins.
Only runtime source and upstream license are distributed.
../html5-autoload.php loads it; ../html5-entities.php supplies numeric entity decoding
through PHP's html_entity_decode when mbstring is unavailable.
