# Account participation and relationships

Account directory rows, profile counters, participation tags, and relationship graphs use stored catalog data. They do not call GitHub merely to render a page.

## Directory

`/accounts` lists durable GitHub accounts with a public catalog presence. Search matches login, account type, and publicly visible owned project names without regard to letter case. The directory defaults to ordinary accounts. GitHub User is stored separately and is not treated as proof of a personal or human identity. Organizations, bots, AI agents, and unknown identities stay available through filters. Kind separates personal accounts, organizations, bots, AI agents, and unknown. Sort and pagination run on the server across the eligible catalog. Column headers sort the filtered dataset, not only the current page. Filters stay in the URL.

Default columns are avatar and username, participation tags, observed commits, projects contributed to, merged pull requests, and last observed activity where space permits. Optional columns cover projects owned, issues reported, bugs reported, issues closed, pull requests authored, reviews submitted, account kind, and data coverage. Participation tags are clickable filters and can be combined.

Default order uses observed participation. Automated accounts are not ranked as personal developers. Identity badges appear for organizations, bots, AI agents, and evidenced AI-assisted or automated activity. Ordinary unknown or personal rows do not carry a Human badge.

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
| High activity | Personal or unknown account with at least 100 observed commits or 3 contributed projects |
| Recently observed | First stored participation evidence within 90 days, and the account is not automation. This does not mean the person is a new developer. Older stored GitHub issue or pull request dates keep an established account out of this tag even if XR Radar indexed it recently. |
| Organization | GitHub account type Organization |
| Bot | GitHub account type Bot, a verified registry ID, or login ending in `[bot]` |
| AI agent | Verified registry GitHub ID. Username alone is not used |
| AI-assisted development | Stored commit-level evidence such as an explicit AI co-author trailer |
| Automated contributions | Bot or AI-agent classification, or stored automation evidence |

Tags describe stored roles. They are not a quality score and do not infer personal characteristics.

## Relationship graph

Account profiles include a Developer network: a bounded force-directed ego graph and an accessible table under View all connections. The current account sits at the center. The default Projects view shows up to six strongest direct connections, up to six second-degree connections, and up to four repository hubs from stored evidence. Neighbors come from shared repository contributions, relative commit participation, shared issue and pull request activity, review interactions, and common XR topics. Second-degree selection uses both path edges, shared repositories, relative contribution, pull request and review interactions, cross-project participation, and coverage limits. Popular accounts are not chosen only because of overall activity. Real stored edges between displayed accounts are drawn when evidence exists. Missing evidence is not invented. Network mode keeps the developer-centric graph. Interactions mode shows issue, pull request, and review relationships. Expanding a repository loads more stored contributors within the configured limits and does not call GitHub.

Weights in `account_graph` normalize those signals. Large repositories are down-weighted by contributor count. Automation is hidden by default and down-weighted when included. Edges explain shared repositories, contribution counts, interaction types, and coverage limitations. These are observed ecosystem relationships, not friendships or confirmed collaboration. Rendering uses stored avatars and logins. Internal account IDs are not shown as usernames.

Relationship types can be filtered independently: shared repositories, overlapping commit contributions, issue participation, pull request interactions, code review interactions, maintainer/contributor relationships, and shared technology or topic interests. A type is offered only when stored evidence for that type exists. Direct interactions are issues, pull requests, reviews, and maintainer/contributor roles. Shared repositories, overlapping commits, and shared topics are inferred associations. Filters recalculate relevance and relationship strength from stored PostgreSQL evidence, then select the strongest direct and second-degree connections within the node limits. Changing a filter does not call GitHub. `/accounts/{id}/network` returns the same bounded payload used by the graph. Incomplete historical coverage stays labeled.
