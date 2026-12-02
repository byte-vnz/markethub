# MarketHub System Administrator Manual

For authorized MIS and system administrators. Infrastructure guidance is maintained separately from the end-user manual. Existing rollout and approval gates remain in force.

## Environment and access requirements

The intended environment is the existing local XAMPP installation serving only the application's `public/` directory. The local access address is normally `http://localhost/market-stall/`; MIS must supply the actual authorized address for another workstation. `localhost` refers to the computer on which the browser is running. Do not publish the project root or attempt to expose unrelated XAMPP applications.

Use a current browser capable of JavaScript, cookies, local storage and downloading PDF/DOCX files. Edge and Chrome are practical choices for local training; the project does not publish a certified browser/version support matrix. The interface has desktop and responsive mobile/tablet navigation. Enable JavaScript for map details, charts, confirmations and the mobile drawer. PDF viewing and printing need a compatible viewer; editable contract preview needs Microsoft Word or another authorized compatible DOCX application. Contract PDF conversion depends on a separately configured compatible local converter and may be unavailable.

The source targets PHP 7.4 syntax, Laravel 8.83.29, MySQL and locally compiled Tailwind CSS 3. The available development runtime and disposable tests do not establish actual PHP 7.4 runtime compatibility or MySQL concurrency acceptance. This unsupported stack is not approved for internet-facing production.

## Installation and account provisioning

MIS must first prepare the installation, normal forward migrations, roles, private references and an authorized account. This is an operator manual, not permission to migrate or seed the operational database. Default local administrator provisioning is disabled by default, local/testing only and needs an explicit opt-in with a supplied strong private secret. It preserves existing accounts. Follow `docs/operations/DEFAULT_ADMIN.md`; there is no shipped password or approved production default account.

## Deployment and troubleshooting

Actual deployment, unsupported-stack risks, MySQL locking/UAT and authorized legal/document visual review remain separate acceptance responsibilities. For local URL, HTTP 403 or loading issues, check Apache public-only routing and logs without exposing the project root or changing unrelated XAMPP applications. Configure and test the compatible local converter when contract PDFs are unavailable.

## Detailed runbooks

- [Installation](operations/INSTALLATION.md)
- [Apache routing and rollback](operations/APACHE_403_FIX.md)
- [Default administrator controls](operations/DEFAULT_ADMIN.md)
- [Lease PDF conversion and private storage](STATIC_LEASE_GENERATION.md)
- [Current operator handoff](codex/HANDOFF.md)
- [Documentation authoring and verification](user-manual/BUILD.md)

Requirements above were retained from User Manual v1.14. They are not a new deployment approval or runtime certification.
