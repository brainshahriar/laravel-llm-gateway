# Security policy

## Supported versions

| Version | Supported |
|---|---|
| Latest release | Yes |
| Older releases | No - please upgrade |

## Reporting a vulnerability

**Please do not open a public issue for security problems.**

Report them privately through GitHub:
[Report a vulnerability](https://github.com/brainshahriar/laravel-llm-gateway/security/advisories/new)
(the **Security** tab of this repository, then **Report a vulnerability**).

Please include:

- the package, Laravel and PHP versions
- what an attacker could do, and the steps to reproduce it
- any suggested fix

I aim to acknowledge reports within 7 days. Once a fix is released, the advisory will be published with credit to you, unless you prefer to stay anonymous.

## Areas that matter most

- The dashboard and its `viewLlmDashboard` gate
- Logging of prompt and response bodies (`store_prompts`, `store_responses`)
- API keys, which must never appear in logs, exceptions or the dashboard
