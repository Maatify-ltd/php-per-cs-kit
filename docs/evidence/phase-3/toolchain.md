# Toolchain of the Phase 3 evidence runs

| Item | Value |
|---|---|
| php-cs-fixer | PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors. |
| source commit | `c12acc751f4039935429057f1fadf0e5f62601c1` |
| tool root composer.lock SHA-256 | `89c5412ada5a3474b487d9b4cf61b86a3427584fae7d172c8f60793fec37a6be` |
| tool binary SHA-256 | `8517083aa77606511d5971f8aee7903b4025fb8e41fbdd9333a19d6c819bb19d` |
| PHP | 8.5.13 Darwin NTS |
| bash | GNU bash, version 3.2.57(1)-release (arm64-apple-darwin26) (the harnesses run under the system bash on the study host, a 3.2-compatible dialect) |
| awk | awk version 20200816 |
| diff | Apple diff (based on FreeBSD diff) |
| jq | jq-1.7.1-apple |
| OS | Darwin 27.0.0 arm64 |
| rule sets | `@PER-CS3x0` (effective settings of the three overridden rules: `class_definition` inline_constructor_arguments=false, space_before_parenthesis=true; `method_argument_space` after_heredoc=false; `no_break_comment` default) |
| suite | PER-CS conformance suite 2.0.0, central `028ae948ee1750d7ecb212991dd70049cd42d079`: check.php `2c57168daaca5c907be396d85a85a36e8ef89e60`, fixtures.php `648a66b8066b57d466dee60dd2e967daebd8662e` |
