# Account participation and relationships

Account directory rows, profile counters, participation tags, and relationship graphs use stored catalog data. They do not call GitHub merely to render a page.

## Directory

`/accounts` lists durable GitHub accounts with a public catalog presence. Search matches login, account type, and publicly visible owned project names without regard to letter case. Kind separates human accounts, organizations, and automation. Sort and pagination run on the server across the eligible catalog.

Default order ranks human accounts first, then organizations, then automation, using observed participation inside each group. Automation is not ranked as a human developer.

Observed commits are the latest stored contribution counts. Projects contributed to is a distinct repository count. Those figures are not interchangeable. Missing coverage stays blank. A stored zero appears only after coverage exists. Sampled or capped history is labeled. Uncollected activity is not treated as inactivity.

## Configurable tags

Rules live in `laravel/config/radar.php` under `account_classification`.

| Tag | Default rule |
|---|---|
| Project owner | At least one publicly visible owned repository |
| Core contributor | At least 50 stored commits on one project, and the account is not automation |
| Cross-project contributor | Stored commit contributions on at least 2 projects |
| Bug reporter | At least one stored issue labeled bug, after issue coverage exists |
| Reviewer | At least one stored sampled review |
| Maintainer | At least one stored issue close or pull request merge |
| High activity | Human account with at least 100 observed commits or 3 contributed projects |
| New contributor | First stored observation within 90 days, and the account is not automation |
| Organization | GitHub account type Organization |
| Automation | Account type Bot, or login ending in `[bot]` |

Tags describe stored roles. They are not a quality score and do not infer personal characteristics.

## Relationship graph

Account profiles include a bounded force-directed graph and an accessible table. The current account sits at the center. Neighbors come from shared repository contributions, relative commit participation, shared issue and pull request activity, review interactions, and common XR topics.

Weights in `account_graph` normalize those signals. Large repositories are down-weighted by contributor count. Automation is hidden by default and down-weighted when included. Edges explain shared repositories, contribution counts, interaction types, and coverage limitations. These are observed ecosystem relationships, not friendships or confirmed collaboration.
