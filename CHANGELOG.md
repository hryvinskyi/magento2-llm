# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] - 2026-12-15

### Added
- A third ability for other modules: conversations with tools (`Api\ConversationInterface::converse()`). One call is one model turn; the reply holds text, tool calls and an opaque provider continuation. Requests are built with `Api\Data\ConversationRequestFactoryInterface` and checked against their declared tools.
- `Api\Protocol\ConversationProtocolInterface` and its pool, which provider modules fill to support conversations.
- The **Conversations** provider setting, independent of Writing and Decisions. The Usage page shows the conversation connection when there is no writing default.
- The shared monthly budget and settled model spending in USD through `Api\MonthlyUsageInterface`.
- Composer suggests `hryvinskyi/magento2-llm-chat`.

### Changed
- The transport retries a 429, 502, 503 or 504 answer only outside conversations, so a paid conversation turn is never sent twice.
- The journal masks stored API keys in the text, subject and reason; a conversation request or answer that is truncated and cannot be redacted safely is stored empty.

## [1.0.1] - 2026-12-09

### Added
- Composer suggests `hryvinskyi/magento2-llm-anthropic`, `hryvinskyi/magento2-llm-gemini`,
  `hryvinskyi/magento2-llm-openai` and `hryvinskyi/magento2-llm-systemone`.

## [1.0.0] - 2026-11-30

### Added
- Two abilities for other modules: typed decisions (`Api\DecisionMakerInterface`) and writing (`Api\TextWriterInterface`), each on behalf of a registered feature, every expected refusal an outcome of the result.
- A provider registry, protocol pool, model listings and connection probes that provider modules fill as data; provider presentation and model catalogues with prices; manual prices for models a catalogue does not price.
- An outbound transport on Symfony's HTTP client: `https` only, the host checked and pinned, private ranges refused unless allowed in `app/etc/env.php`, no proxy, timeouts, a 1 MiB answer cap, one retry, credentials redacted everywhere.
- Credentials stored encrypted and bound to the endpoint they were saved with; a provider that refuses its key is paused until a new key or a passing test.
- Feature settings (switch, provider, model tier, daily limit), a monthly money budget with reserve-and-settle, a notice at 80 % and when it is used up.
- The call journal with tokens, cost, price source, who asked and what the call was about; texts kept for 90 days by default; daily counts kept 400 days.
- The setup wizard *System › AI Models › Setup* (Provider, Connect, Models, Features, Limits) on `hryvinskyi/magento2-admin-setup-wizard`, and the *Usage* page on the `hryvinskyi/magento2-admin-ui` island host.
- Admin wording in `en_US` and 25 more locales, machine-translated.
