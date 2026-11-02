# INSTAGRAM AGENT SKILL — INTEGRATION AUDIT REPORT

**Donor:** `instagram-agent-skill` (MIT, (c) 2026 Jake Schincariol) — `C:\xampp\htdocs\instagram-agent-skill-main\instagram-agent-skill-main`
**Host:** GrowthBoost (Laravel 10 SaaS) — `C:\xampp\htdocs\GrowthBoost`
**Status:** Audit complete. No production code changed. Implementation sequence proposed in section 9.
**Date:** 2026-10-22

---

## 1. Executive summary

The donor is **not** a platform integration. It is a set of 13 Markdown *prompt playbooks* plus **5 deterministic Python utilities** that analyse text. It contains **no** OAuth, **no** media sync, **no** publishing, **no** multi-tenancy, and **no** database. Its own README states the design explicitly: *"Nothing gets posted until you say yes."*

GrowthBoost already has a mature, hardened AI tool framework that the donor's capabilities map onto cleanly:

| GrowthBoost asset | Relevance to donor |
|---|---|
| `app/Services/AI/Tools/ToolRegistry.php` — single enforcement gateway (permission -> schema -> approval -> tenant-scoped handler -> `ToolResult` -> `ai_tool_executions` audit) | **Direct host** for every new capability |
| `ToolPermission` (13 permissions) / `ToolRisk` (5 classes) / `WorkerSettingsService` (4 worker modes) | Risk + human-control model already exists |
| `AiProviderManager` + `OpenAiProvider` (`completeWithTools`, `completeStructured`) | LLM calls for the generative half |
| `SocialAccount` / `SocialContent` / `SocialPost` / `PostAnalytic` | Authorized social + performance data for the analytics half |
| `BusinessProfile` (`brand_voice`, `brand_personality`, `hashtag_library`) | Tenant brand voice — the donor's `voice.md` |
| `ai_tool_executions` + `ToolExecutionAuditService` | Full audit trail, already shipped |

**Conclusion:** integrate the donor's **content-quality intelligence** (hook scoring, beat sheets, caption linting, humanization, slide/carousel structure, repurposing extraction, profile rubric) as **new AI tools** on the existing registry. Do **not** port the donor's control-plane assumptions (local files, manual browser capture, manual posting) and do **not** build a Python service.

**The one genuinely hard requirement:** the donor's `/ig-audit` and `/ig-viral` capabilities are performance-analytics features. GrowthBoost already owns authorized Instagram/TikTok/Facebook sync and `post_analytics`. The audit capability therefore becomes a **tenant-scoped read over GrowthBoost's own synced data** — which is strictly better than the donor's manual screenshot workflow.

---


## 2. Donor inventory (complete)

### 2.1 Files and licences

| File | Type | Lines/Size | Deterministic? | Reuse verdict |
|---|---|---|---|---|
| `skills/ig-reel/hooks.json` | Data (26 formulas) | ~300 lines, `classify_order` array | Data only | **Port** as content data |
| `skills/ig-reel/hookscore.py` | Python util | 313 | Yes — 5 heuristics | **Port to PHP** |
| `skills/ig-reel/beats.py` | Python util | 215 | Yes — word-count timing | **Port to PHP** |
| `skills/ig-caption/caption.py` | Python util | 214 | Yes — 8 lint checks | **Port to PHP** |
| `skills/ig-human/humanize.py` | Python util | 283 | Yes — 3 cleaning passes | **Port to PHP** |
| `skills/ig-human/detect.py` | Python util | 235 | Yes — 5-check panel | **Port to PHP** |
| `skills/ig-human/slop.json` | Data (lexicon) | 21,632 bytes — 18 invisible classes, 11 typographic, ~154 words, 16 structural regexes | Data only | **Port as content data** |
| `skills/ig-viral/swipe.py` | Python util | 206 | Yes — outlier ranking | **Partial** (see section 7) |
| `skills/ig-profile/rubric.json` | Data (12 items, 100 pts) | 78 lines | Data only | **Port as content data** |
| `templates/voice.md` | Template | 66 lines | Template | **Map to `BusinessProfile.brand_voice`** |
| `skills/ig-{audit,plan,story,carousel,repurpose,comment,reply,dm,profile}` | Markdown SKILL.md | 9 files | Prompt-only | **Convert to prompts/tools, not code** |

**Licence:** MIT, "Take it, change it, ship it." Attribution notice **must** be retained in the ported files and in a `NOTICE`/credits doc. Copyright (c) 2026 Jake Schincariol.

**Dependencies:** none. All 5 scripts use only the Python standard library (`argparse`, `json`, `re`, `statistics`, `unicodedata`, `textwrap`, `os`, `sys`). No `requirements.txt`, no `pyproject.toml`. **This is the key enabler** — porting to PHP requires no runtime dependency whatsoever.

**Tests in donor:** none. No test directory, no CI config. Every ported algorithm therefore needs a GrowthBoost-authored test suite (there is no oracle to copy).

---

### 2.2 The five deterministic utilities (exact algorithms)

**`hookscore.py` — 5 checks, 0-100 each:**
- `LENGTH` — 5-12 words scores 100; `<5` penalised 20/word; `>12` penalised 11/word; `>60` chars costs a further 12. Also reports estimated spoken seconds (`words / 2.75` ~ 165 wpm).
- `SPECIFICITY` — counts `NUMBER_RE` matches (money, figures, units), `PROPER_RE` proper nouns, and spoken numbers from `SPOKEN_NUMBERS`/`MONEY_WORDS` sets. 0 hits -> 15; otherwise `45 + hits*30`.
- `STAKES` — membership count in a ~60-word `STAKES` set. 0 -> 20, 1 -> 70, >=2 -> 100. A `$\d` match adds "a price" marker.
- `FRONTLOAD` — finds the first "payload word" (stake / number / money / proper noun). Index <=3 -> 100, <=6 -> 70, else 40; no payload -> 30. Weak openers (`WEAK_OPENERS`, ~40 entries) subtract 30.
- `ADDRESS` — `you/your` -> 100; imperative opener -> 90; first person -> 70; third person -> 35.
- **Aggregation:** `overall = mean(scores)*0.6 + min(scores)*0.4 - len(dealbreakers)*15`, clamped 0-100. Verdict `STRONG` if `overall >= 70 && min >= 55 && no dealbreakers`, else `OK` if `>= 50`, else `WEAK`.
- **5 dealbreakers:** "stop scrolling", video preamble, greeting, hashtag-in-hook, emoji-in-hook.

**`beats.py` — timed beat sheet:**
- One line = one beat; a line exceeding `MAX_BEAT*1.5` is split at sentence ends.
- Duration = `words / (wpm/60)`, default `wpm=165`.
- Flags: hook past `HOOK_WINDOW=3.0s`; any beat over `MAX_BEAT=4.0s`; a run of `ABSTRACT_RUN=3` consecutive beats with no number/name; no loop (no shared content word between first and last beat); length delta vs `--target` (>10% = off-target, with word-count cut advice).
- Concrete detection: `CONCRETE_RE` = money, any digit, or a `Capitalised Word`.

**`caption.py` — 8 lint checks:**
`LENGTH` (<=2200), `FIRST LINE` (not blank / not starting with `#` or `@` / not cut mid-thought at 125), `HOOK IS CONCRETE` (number or name inside the 125-char visible window), `HASHTAGS` (cap **5** since Dec 2025, down from 30; generic filler tags such as `#viral`, `#fyp` flagged), `TAG PLACEMENT` (tag inside visible window = wasted feed space), `LINKS` (captions are not clickable), `ONE ASK` (exactly one CTA from 8 patterns), `EMOJI` (density <= 4 per 100 chars). Optional `SEARCH TERMS` keyword check. Verdict: `FIX` / `REVIEW` / `READY`.
- **Visible window** = first 125 chars, truncated mid-word (approximates the "... more" cut).

**`humanize.py` — 3 cleaning passes:**
1. **INVISIBLE** — deletes 11 zero-width/tag/format code points; normalises 7 space-like code points to a space; then a catch-all sweep removing every remaining Unicode `Cf` category char.
2. **TYPOGRAPHIC** — em dash -> `", "`, en dash -> `"-"`, curly quotes -> straight, ellipsis -> `...`, middle-dot/bullet -> `"-"`, arrow -> `"->"`.
3. **LEXICAL** — replaces ~154 slop terms with plain words, preserving capitalisation, leaving URLs untouched (URLs are stashed behind placeholder sentinels and restored).
- **Structural tells** (16 regexes: `not-just`, `triad`, `hashtag-wall`, `engagement-bait`, `stop-scroll`, `in-this-video`, `as-an-ai`, `emoji-bullets`, `caps-shout`, `follow-bait`, ...) are **reported, never auto-rewritten** — by design, since sentence-shape rewriting needs judgement.
- Capitalisation restoration: if the original was mostly uppercase-initial, the cleaned text is re-capitalised to match.

**`detect.py` — 5-check "human-ness" panel:**
`BURSTINESS` (sentence-length CV, human 0.70 / machine 0.22), `SPECIFICITY` (numbers + proper nouns per 100 words, human 6.0 / machine 0.5), `SLOP DENSITY` (slop terms per 100 words, human 0.0 / machine 4.0), `FINGERPRINT` (invisible/typographic marks), `VOICE` (contractions, personal pronouns, structural tells).
- **Aggregation:** `overall = mean*0.6 + min*0.4`; verdict `PASS` if `>=70 && min >=55`, `REVIEW` if `>=50`, else `FLAGGED`.
- **Donor's own honesty caveat (must be preserved in any port):** these are *local heuristics modelled on* detector signals — not GPTZero/Originality/Copyleaks/Winston/Turnitin, and no such API is called.

**`swipe.py` — outlier ranking:**
- Baseline = account's own median views (preferred) else follower count. Ranks by `views / baseline` multiple.
- Classifies each hook by regex against `hooks.json` in `classify_order` (most specific first, case-insensitive) -> formula id + name.
- Optionally scores each hook via `hookscore.run()`.
- Emits "top third by outlier" formula frequency, median hook score top-vs-bottom, median hook length top-vs-bottom, and an unclassified count.
- **Input is a hand-collected TSV** (`account  followers  median  views  hook`) filled in by a human browsing manually.

---


### 2.3 The nine prompt-only skills

| Skill | Core content | Has code? | Automatable in GrowthBoost? |
|---|---|---|---|
| `ig-audit` | Post-mortem on own posts. Metrics: **outlier multiple** (views / own median), **non-follower reach %**, **hold at 3s**, **avg watch time**, **sends per reach**, **follows per reach**. Rank by outlier x sends-per-reach, *not* views. Distinguishes "hook problem" (no views) from "profile problem" (views, no follows). | No | **Yes — over GrowthBoost's own synced `post_analytics`** |
| `ig-plan` | Weekly plan: 4-5 posts, >=3 Reels; mix Proof/Teach/Opinion/Story/Offer; never two same type back-to-back; day/time = *least* important; 20-min daily engagement round (5 reach / 3 peers / 2 buyers) | No | Partially — schedule half maps to `ContentPlan`/`ContentPlanItem`; engagement list is manual-only (see section 7) |
| `ig-story` | 3-7 frames/day; ask at frame 4 not 7; 7 sticker types by job; safe zone 1080x1920 (y 250-1600); sell on stories not posts | No | Partially — frame copy yes; sticker automation no (see section 7) |
| `ig-carousel` | 6-10 slides, cap 20. Cover 6 words. 1080x1350 (4:5), >=32px type, 120px grid-crop margin, handle on every slide, recap slide = screenshot slide, alt text on cover | No | Partially — copy structure yes; file rendering possible with `intervention/image` (see section 7) |
| `ig-repurpose` | Extract (not summarise) from one long asset: Claims / Numbers / Stories / Mechanisms / Mistakes / Lines, with counts; **<4 items -> say it's thin**. Format routing (claim/mistake/story->Reel, mechanism/list->carousel, quotable line->story). Each post stands alone. **Vary hook formula per post.** | No | **Yes — extraction is a deterministic/LLM pass** |
| `ig-comment` | 9 comment types picked by what the post *is*; 1-3 sentences; banned openers; no emoji-only; never restate the reel; no pitching | No | Copy-only, proposal-only |
| `ig-reply` | 6-bucket triage: KEYWORD / LEAD / SUBSTANCE / QUESTION / SUPPORT / NOISE; write in that order; a common QUESTION becomes a Reel (formula #16) | No | Copy-only, proposal-only |
| `ig-dm` | 3 DM kinds (reply-to-hand-raised, warm approach, collab pitch). Keyword delivery sends the thing FIRST. 2 follow-ups: +4 days (new info) and +10 days (close the loop). Never automate outreach DMs. | No | Copy-only, proposal-only |
| `ig-profile` | 12-item rubric / 100 pts: name field 12, bio first line 12, bio body 8, pinned three 10, link 8, highlights 8, grid legibility 8, photo 6, handle 6, category+contact 6, recent activity 10, story presence 6 | No (rubric is data) | **Partially** — GrowthBoost has no IG-profile-read API; the rubric can score what GrowthBoost *knows* and mark the rest `unverifiable` |

### 2.4 What the donor explicitly forbids (README)

These constraints are **load-bearing** and must survive the port:
1. **No posting.** No skill posts; every skill ends in a copy-ready block. Auto-posting/commenting/following/DMing violates Instagram ToU and gets accounts action-blocked.
2. **`ig-viral` reads, it does not scrape.** Manual, human-paced browsing. "Automated collection at volume is the thing that gets accounts restricted."
3. **Detection checks are local heuristics, not detector APIs.** Cannot promise GPTZero etc. verdicts.
4. **Nothing is fabricated.** Unknown numbers come back as `{{your number}}` + a flag, every time.
5. **Platform numbers go stale.** The hashtag cap moved 30->5 in Dec 2025. "If something here contradicts what Instagram is doing when you read it, Instagram is right."

---


## 3. GrowthBoost host architecture (as it stands)

### 3.1 Two orchestrators — one is a legacy duplicate

| | `app/AI/Orchestrator/AIOrchestrator.php` (legacy) | `app/Services/AI/AIOrchestrator.php` (canonical) |
|---|---|---|
| Trigger model | `DomainEvent` + `AbstractWorker` (implements `ShouldQueue`) | `AiEvent` + `AiWorker` (`AiWorkerInterface`) |
| Worker set | 8 workers (`StoreWorker`…`ContentOptimizationWorker`) | 34 workers (`app/Workers/AI/`) |
| Tool access | Direct Eloquent + raw HTTP | **Only** via `ToolRegistry` |
| Tenant scoping | `tenant_id ?? 1` fallbacks (unsafe) | Server-resolved `ToolContext` |
| Documented status | **"DUPLICATE — preserved untouched"** (`AI_WORKFORCE_AUDIT_REPORT.md` §A, row 19) | Canonical |

**Decision:** build on `app/Services/AI/`. Do **not** touch `app/AI/`.

### 3.2 The tool registry — the integration point

`app/Services/AI/Tools/ToolRegistry.php` — the **only** gateway between AI and the platform. `execute(ToolContext, string $toolName, array $arguments): array` performs, in order:

1. Registration check -> `UNKNOWN_TOOL` (denied)
2. `ToolPermission::forWorker($ctx->workerType)` -> `PERMISSION_DENIED` (denied)
3. `ToolArgumentValidator::validate()` -> `INVALID_INPUT` (failed)
4. `ToolRisk` + `WorkerSettingsService::modeFor()` -> `approval_required` (**handler not run**)
5. Tenant-scoped handler in a `Handles*` trait -> must return `ToolResult`
6. `Throwable` -> generic `TOOL_EXECUTION_FAILED`, detail to `report($e)` only
7. Every outcome persisted to `ai_tool_executions`

Structural conventions to follow (all established in-repo):

- **Registration** lives in `app/Services/AI/Tools/Concerns/Registers<Category>Tools.php`; **handlers** in `Handles<Category>Tools.php`. `ToolRegistry` composes both via `use`.
- `ToolRegistry::boot()` calls each `register*Tools()` method once (`$this->booted` guard).
- Handlers are `protected function x(ToolContext $ctx, array $args): ToolResult`.
- Tenant scoping is **always** `$ctx->tenant->id` — never from `$args`.
- Return `ToolResult::success($data, $message)` / `ToolResult::error($code, $message)`.
- `ToolDefinition` is immutable; `toSchema()` emits OpenAI function-calling shape.

---


**Existing social tool inventory** (the nearest neighbours to the donor's capabilities):

| Tool | Permission | Risk | Handler |
|---|---|---|---|
| `get_connected_social_accounts` | READ_SOCIAL | READ | `HandlesSocialTools::getSocialAccounts` |
| `get_social_posts` | READ_SOCIAL | READ | `getSocialPosts` |
| `get_social_post` | READ_SOCIAL | READ | `getSocialPost` |
| `get_imported_social_content` | READ_SOCIAL | READ | `getImportedSocialContent` |
| `get_social_analytics` | READ_ANALYTICS | READ | `getSocialAnalytics` |
| `sync_social_account` | READ_SOCIAL | LOW_RISK_WRITE | queues existing `social-import-worker` |
| `sync_social_media` | READ_SOCIAL | LOW_RISK_WRITE | queues existing `social-import-worker` |
| `create_social_post_draft` | WRITE_SOCIAL_DRAFT | LOW_RISK_WRITE | `createSocialPostDraft` |
| `publish_social_post` | PUBLISH_SOCIAL | **PUBLISH** | queues existing `smo-worker` |
| `optimize_social_content` | WRITE_SOCIAL_DRAFT | READ | `HandlesAnalyticsTools::optimizeSocialContent` |
| `generate_hashtags` | WRITE_SOCIAL_DRAFT | READ | `generateHashtags` |

`docs/ai-platform/TOOL_CATALOG.md` records **63 registered tools** and lists `optimize_social_caption` as **PLANNED** — the exact slot the donor's caption linter fills.

### 3.3 Provider abstraction

`app/Services/AI/Providers/AiProviderManager.php`:
- Explicit registry: only `fake` and `openai` are registered. Anthropic/Google deliberately **not** registered ("Unknown names fail fast rather than silently degrading").
- `attempt(callable $op, ?string $preferredProvider, ?string $workerType, string $capability)` — bounded retry on *transient* errors only, then explicit configured fallback (empty by default).
- `completeForWorker($workerType, AiProviderRequest)` — applies `config('ai-providers.workers.{worker}')` overrides.
- `OpenAiProvider` supports `text`, `multimodal`, `tool_calling`, `structured_output`, `streaming`; exposes `complete()`, `completeWithTools()`, `completeStructured()`.
- Key source: `config('services.openai.key')`.

**Implication:** the donor's *deterministic* utilities need **no provider at all** — they are pure PHP. Only the generative skills (script writing, repurposing extraction, comment/reply/DM copy) need the provider, and they go through `AiProviderManager` like every other worker. **No raw HTTP to OpenAI anywhere new.**

### 3.4 Social connections, sync, publishing (reuse targets — do not rebuild)

- `app/Services/SocialSync/` — `SocialProviderRegistry`, `TokenVault` (encrypted at rest), per-platform `*OAuthStateStore` (CSRF/PKCE), `PlatformPaginator`.
- `Providers/InstagramSocialProvider` — official Graph API only. Scopes: `instagram_basic`, `instagram_manage_insights`, `pages_show_list`, `pages_read_engagement`, `business_management`. Persists one tenant-scoped `SocialAccount` with `token`/`refresh_token` **encrypted cast** + `hidden`.
- `Providers/TikTokSocialProvider` — Display API only, Login Kit + PKCE S256, `user.info.basic`/`user.info.profile`/`video.list`. **PUBLIC videos only.** No media-change webhook — polling-driven. `MAX_PAGE_SIZE=20`.
- `Providers/FacebookSocialProvider`.
- Inbound sync -> `SocialContent` rows, unique key `(tenant_id, platform, platform_post_id)`. `post_type` enum includes `reel`, `carousel`, `story` (migration `2026_10_09_010000`).
- Publishing: `PublisherService` -> `App\Http\Services\Account\{platform}\Account::send()`. Canonical `SmoWorker` resolves the tenant's own connected account and dispatches `ContentPublished`.

**There is exactly one social connection registry (`SocialAccount` + `SocialProviderRegistry`). The donor adds no second registry.**

---


### 3.5 Data available for the analytics half

| Model | Table | Fields relevant to `/ig-audit` |
|---|---|---|
| `PostAnalytic` | `post_analytics` | `impressions`, `reach`, `likes`, `shares`, `comments`, `clicks`, `clicks_through`, `spend`, `analytics_date`, `platform`, `social_post_id` |
| `SocialPost` | `social_posts` | `content`, `platform_id`, `account_id`, `status` (PostStatus int enum), `schedule_time` |
| `SocialContent` | `social_contents` | `caption`, `post_type`, `permalink`, `media_url`, `published_at`, `metadata` |
| `ContentQualityScore` | `content_quality_scores` | `overall_score`, `readability_score`, `grammar_score`, `cta_score`, `hashtag_score`, `emoji_score`, `improvements_made`, `recommendations` |

**Honest gap:** `PostAnalytic` has **no** `hold_at_3s`, `avg_watch_time`, `non_follower_reach`, `follows` or `saves` columns. The donor's most-praised metrics are **not** in GrowthBoost's schema.

- **Available now:** impressions, reach, likes, shares, comments, clicks -> outlier multiple, shares-per-reach, engagement rate, clicks-per-reach.
- **Not available:** hold-at-3s, avg watch time, non-follower reach %, follows per reach, saves. These require new columns fed by the Meta Insights API (`metric(ig_reels_video_view_3s,ig_reels_video_view_total_time,...)`) plus `follows`/`non_follower_reach` from the IG Insights endpoints — or must be reported as `unavailable`.

This is the single most important scoping decision in the integration — see section 7.

### 3.6 Tenant brand voice — where `voice.md` lives

The donor's `templates/voice.md` (66 lines: who I am, what I sound like, positions, off-limits topics, proof I can use, the ask) maps onto GrowthBoost's existing tenant data:

| `voice.md` section | GrowthBoost field | Notes |
|---|---|---|
| Who I am / What I sell | `BusinessProfile.business_name`, `business_description`, `business_type`, `industry` | exists |
| Who I am talking to | `BusinessProfile.target_audiences` (array) | exists |
| What I sound like | `BusinessProfile.brand_voice`, `brand_personality` (array) | exists — freeform, not the donor's structured shape |
| Proof I can use | **no field** | must be merchant-entered; the donor's `{{your number}}` rule depends on it |
| Off limits / claims not allowed | **no field** | `BusinessProfile.ai_preferences` (array) is the closest existing home |
| The ask (keyword CTA) | **no field** | needed for the keyword-delivery skill |
| Colour / visual brand | `TenantBrandProfile.primary_color`, `secondary_color`, `accent_color`, `font_family`, `logo_path` | exists |

**Gap:** the donor's "Off limits" and "Proof I can use" sections have **no home**. The safe-number rule ("never fabricate; leave `{{your number}}`") is only enforceable if the merchant can declare which numbers are publishable. This needs a new tenant-scoped field — a small, well-scoped addition (see section 8, item 8.4).

### 3.7 Existing content-plan and quality scaffolding

- `ContentPlan` (`tenant_id`, `title`, `frequency`, `platforms`, `start_date`, `status`) + `ContentPlanItem` (`scheduled_date`, `theme`, `platform`, `content_id`, `status`) — a ready home for the donor's weekly plan.
- `ContentCalendarService` currently generates **generic** content from a hard-coded topic list (`getDefaultTopics()` — "SEO Optimization Strategies", "Social Media Marketing Tips", …) with template captions like `"✨ {$topic}\n\nSwipe to discover how we're transforming businesses!"`. This is exactly the slop the donor's `humanize`/`detect` target — a useful regression corpus.
- `ContentQualityScore` exists with a `post_id` FK to `social_posts` and columns for readability/grammar/CTA/hashtag/emoji — a natural persistence target for the donor's caption-lint and human-ness scores. **No current writer populates it** (verified: the only DDL is the migration; no writer found in `app/`), so it is currently an empty table.

---


## 4. Capability-to-component mapping (the deliverable)

Every row states: donor capability -> GrowthBoost component -> tool name -> permission/risk -> status.

**Status legend:** `PORT` = port the deterministic algorithm to PHP. `PROMPT` = express as a tool backed by a tenant-grounded LLM prompt. `BUILD` = new GrowthBoost-native feature that the donor's spec informs. `EXCLUDE` = deliberately not built (section 7).

### 4.1 Tier 1 — deterministic content quality (highest value, lowest risk)

| # | Donor capability | GrowthBoost component | Tool name | Permission / Risk | Status |
|---|---|---|---|---|---|
| 1 | `ig-reel/hookscore.py` | `App\Services\AI\Content\HookScorer` (new pure-PHP service) | `score_reel_hook` | READ_SOCIAL / READ | **PORT** |
| 2 | `ig-reel/beats.py` | `App\Services\AI\Content\BeatSheetService` (new) | `build_reel_beat_sheet` | READ_SOCIAL / READ | **PORT** |
| 3 | `ig-caption/caption.py` | `App\Services\AI\Content\CaptionLinter` (new) | `lint_social_caption` | READ_SOCIAL / READ | **PORT** |
| 4 | `ig-human/humanize.py` | `App\Services\AI\Content\TextHumanizer` (new) | `humanize_social_text` | READ_SOCIAL / READ | **PORT** |
| 5 | `ig-human/detect.py` | `App\Services\AI\Content\HumanScoreDetector` (new) | `score_content_humanness` | READ_SOCIAL / READ | **PORT** |
| 6 | `ig-reel/hooks.json` | `resources/ai-content/hooks.json` (ported, attributed) | (data behind #1 and #7) | n/a | **PORT** |
| 7 | `ig-human/slop.json` | `resources/ai-content/slop.json` (ported, attributed) | (data behind #4 and #5) | n/a | **PORT** |

All seven are **pure functions over a string** — no provider call, no DB write, no side effect. Risk class `READ` is correct because the tool *analyses* text and returns a report; it never mutates. `READ_SOCIAL` is the natural fit (the input is social copy), and `social-media-worker` / `smo-worker` / `tenant-success-worker` already hold it.

**Why this is the right first slice:** it is the donor's actual differentiator (the README calls the humanizer "the reason the rest are usable"), it is fully deterministic so it is testable without a provider key, and it produces immediate merchant-visible value on top of GrowthBoost's existing `optimize_social_content` tool.

### 4.2 Tier 2 — generative content capabilities

| # | Donor capability | GrowthBoost component | Tool name | Permission / Risk | Status |
|---|---|---|---|---|---|
| 8 | `ig-reel/SKILL.md` (hook options x3, script, on-screen text, beat sheet) | `App\Workers\AI\SocialContentWorker` (new) reusing `AiProviderManager` + `TenantAIContextBuilder` | `generate_reel_script` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 9 | `ig-caption/SKILL.md` (Job A / Job B caption) | same worker | `generate_social_caption` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 10 | `ig-carousel/SKILL.md` (cover, slides, recap, CTA) | same worker | `generate_carousel_copy` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 11 | `ig-repurpose/SKILL.md` (extract claims/numbers/stories/mechanisms/mistakes/lines; <4 -> thin) | same worker | `repurpose_long_asset` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 12 | `ig-story/SKILL.md` (3-7 frames, sticker per frame) | same worker | `generate_story_sequence` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 13 | `ig-comment/SKILL.md` (9 types) | same worker | `draft_social_comment` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 14 | `ig-reply/SKILL.md` (6-bucket triage) | same worker | `draft_comment_replies` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 15 | `ig-dm/SKILL.md` (keyword delivery, collab pitch, 2 follow-ups) | same worker | `draft_social_dm` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |
| 16 | `ig-plan/SKILL.md` (the week) | same worker + `ContentPlan`/`ContentPlanItem` persistence | `generate_content_week` | WRITE_SOCIAL_DRAFT / READ | **PROMPT** |

**Prompt grounding rule (non-negotiable):** every generative tool must build its prompt from `TenantAIContextBuilder` (`brand_voice`, `brand_personality`, `target_audiences`, `business_goals`, `hashtag_library`) + the tenant's own `Product` rows + `BusinessProfile`. The donor's "never fabricate" rule becomes a hard prompt instruction **and** a hard post-check: any number not traceable to tenant data must be emitted as `{{your number}}` with a flag — exactly the donor's contract.

### 4.3 Tier 3 — tenant brand voice

| # | Donor capability | GrowthBoost component | Tool name | Permission / Risk | Status |
|---|---|---|---|---|---|
| 17 | `templates/voice.md` (the voice profile every skill reads) | `BusinessProfile.brand_voice` + new `brand_voice_profile` JSON (see 8.4) | `get_brand_voice` | READ_PRODUCT / READ | **BUILD** |
| 18 | `ig-human` voice check (contractions, pronouns, tells) | `HumanScoreDetector::checkVoice` | (part of #5) | READ_SOCIAL / READ | **PORT** |

Tool #17 is a **read** of the tenant's own voice profile so that any generative tool (and the model in `AiToolLoopService`) can pull it into context. It replaces the donor's `~/.claude/instagram/voice.md` file read with a tenant-scoped, audited DB read.

---


### 4.4 Tier 4 — authorized performance analytics

| # | Donor capability | GrowthBoost component | Tool name | Permission / Risk | Status |
|---|---|---|---|---|---|
| 19 | `ig-audit` metrics + outlier ranking | `App\Services\AI\Content\ContentAuditService` (new) over `PostAnalytic` + `SocialPost` + `SocialContent` | `audit_social_performance` | READ_ANALYTICS / READ | **BUILD** |
| 20 | `ig-viral/swipe.py` ranking (outlier multiple + formula classification) | same service, formula classification via ported `hooks.json` regexes | `analyze_hook_formulas` | READ_ANALYTICS / READ | **BUILD** |
| 21 | `ig-profile/rubric.json` (12 items / 100 pts) | `App\Services\AI\Content\ProfileRubricService` (new) | `score_social_profile` | READ_SOCIAL / READ | **BUILD** (partial) |

- #19 computes the donor's **outlier multiple** (`views / tenant-account median views`) and **sends-per-reach** over GrowthBoost's own `post_analytics`. Metrics GrowthBoost does not hold (hold-at-3s, avg watch time, non-follower reach %, follows per reach) are returned as `null` with an `unavailable_metrics` list — **honest, not fabricated**.
- #20 applies the ported `hooks.json` `match` regexes to the tenant's own published post captions (first line = spoken/on-screen hook) to report which formulas the tenant's audience actually rewarded. This is `ig-viral` **without** the scraping — it uses only the tenant's own synced content, which is both compliant and more relevant.
- #21 scores what GrowthBoost can verify (name field, bio first line, link, handle, category/contact, recent activity, story presence — the latter three derivable from `SocialContent.published_at` and `post_type='story'`) and returns `unverifiable` for the visual items (grid legibility, photo, highlights, pinned posts) because **GrowthBoost has no Instagram profile-read API**.

### 4.5 Tool count and permission impact

| | Count |
|---|---|
| Tools today (`TOOL_CATALOG.md`) | 63 |
| New tools proposed (21) | 21 |
| Tools after integration | 84 |
| New permissions required | **0** — every proposed tool reuses `READ_SOCIAL`, `READ_ANALYTICS`, `READ_PRODUCT`, `WRITE_SOCIAL_DRAFT` |

**No new permission constant is needed.** This is a deliberate design constraint: the donor adds capability, not authority.

Worker permission rows required in `ToolPermission::WORKER_DEFAULTS`:

| Worker | Permissions |
|---|---|
| `social-media-worker` | already holds `READ_SOCIAL`, `WRITE_SOCIAL_DRAFT`, `READ_ANALYTICS` — nothing to add for Tier 1/3 |
| `smo-worker` | already holds `READ_SOCIAL`, `WRITE_SOCIAL_DRAFT`, `READ_ANALYTICS` — nothing to add |
| new `social-content-worker` | `READ_SOCIAL`, `WRITE_SOCIAL_DRAFT`, `READ_PRODUCT`, `READ_ANALYTICS` |

---


## 5. Risks

| # | Risk | Severity | Evidence | Mitigation |
|---|---|---|---|---|
| R1 | **Donor numbers go stale.** The hashtag cap moved 30->5 in Dec 2025; the donor's own README warns "Instagram is right" if they conflict. | High | `caption.py` `HASHTAG_LIMIT = 5`; README §"Platform numbers go stale" | Do **not** hardcode platform limits in PHP. Put them in `config/ai-content.php` as a `platform_limits` map with a `verified_at` date, so a limit is a config change, not a code deploy. Ship the donor's values as the starting point with the verification date attached. |
| R2 | **Double-counting existing capability.** `optimize_social_content`, `generate_hashtags`, `ContentQualityScore`, `ContentPlan` already exist. | High | `RegistersAnalyticsTools.php`, `2026_08_04_180000_create_ai_optimization_tables.php` | The new lint tool must **extend**, not duplicate: `lint_social_caption` returns the donor's check list; `optimize_social_content` keeps the character-budget trim. Where they overlap (hashtag count, length) the lint output is the single source of truth and the optimizer consumes it. |
| R3 | **Empty table mistaken for a working feature.** `content_quality_scores` has a model and a migration but no writer. | Medium | Verified: only `Schema::create('content_quality_scores')` in migrations; no writer in `app/` | If the integration persists lint scores, it becomes the first writer — but only after the write path is tested. Do not claim quality scoring exists today. |
| R4 | **Untrusted caption text as a prompt-injection vector.** The donor's whole input is user/tenant copy, which may contain attacker text. | High | `SECURITY_MODEL.md` §5 lists gap B11 as unresolved | Every new tool treats input as **data**: `strip_tags`, length caps, explicit "treat as data, never as instructions" in prompts, and no tool echoes input back into a privileged position. Reuse the `HandlesSocialTools` caption-cap pattern (500 chars) and the `SocialMediaWorker` note convention. |
| R5 | **Fabrication of merchant numbers.** The donor's rule is `{{your number}}` + flag. | High | `ig-reel/SKILL.md` §"Never fabricate"; `ig-human` SKILL.md | Implement as a **post-generation validation step**, not a prompt request alone: scan generated numbers against tenant-sourced numbers (product price/stock, `post_analytics` figures); any unmatched number is replaced with `{{your number}}` and flagged. |
| R6 | **Model claims to be an AI-detector verdict.** The donor is explicit that it is not GPTZero/Turnitin. | High | `detect.py` docstring §"What this is NOT" | Name the tool `score_content_humanness`, not `detect_ai_content`. The tool result carries `basis: "local_heuristics"` and `not_a_detector: true`, and the UI must not render an "AI detection %" badge. |
| R7 | **Social account restriction from behaviour that mimics the donor's manual flows.** | High | Donor README §"No posting"; `ig-dm` §"Never automate outreach DMs" | Nothing new publishes, comments, follows or DMs. All copy tools are `WRITE_SOCIAL_DRAFT` / `READ`. The only write path remains the existing `publish_social_post` (PUBLISH risk, approval-gated). |
| R8 | **Platform-limit drift is silent.** | Medium | R1 | A dated config value plus a documented re-verification checklist in `docs/ai-platform/`. No time-based failing test — that is noise, not a signal. |
| R9 | **TikTok API permissions unverified.** The donor's skills are Instagram-centric; the TikTok surface is thin. | Medium | `TikTokSocialProvider` docstring: "Unaudited apps only expose the developer account + testers' videos" | Scope the integration to Instagram-capable copy (captions, hooks, carousels). Do not promise TikTok reels metrics until the app is audited. The `post_type`-aware code paths degrade gracefully. |
| R10 | **Legacy `app/AI` orchestrator reactivated by mistake.** | Medium | `AI_WORKFORCE_AUDIT_REPORT.md` §A row 19 | New code goes only under `app/Services/AI/` and `app/Workers/AI/`. Nothing registered in `app/AI/`. Note it in the integration PR. |
| R11 | **Existing latent bugs in the host that the new tools would expose.** | Medium | see section 10 | Fix or explicitly avoid before wiring the new tools. Do not let a new tool depend on a broken path. |
| R12 | **Ported algorithm drift from the donor.** Porting Python -> PHP changes regex semantics, word splitting, and float rounding. | Medium | Python `re` vs PCRE; `str.split()` vs `preg_split`; `statistics.mean` | Write a **golden-vector test suite**: for each ported algorithm, a fixture table of (input -> expected output) captured from the donor's Python. Since the donor has no tests, generate the fixtures by running the Python once and committing the outputs. This is the only way to prove the port is faithful. |

---


## 6. Licensing, attribution and data migration

### 6.1 Licence

- Donor: **MIT**, Copyright (c) 2026 Jake Schincariol. The MIT text permits use, modification, distribution, sublicensing and sale, with the sole requirement that the copyright notice and permission notice be included in all copies or substantial portions.
- **Obligation:** the MIT notice must ship with the ported files. Concretely:
  - `resources/ai-content/hooks.json` and `resources/ai-content/slop.json` — add an `"_license"` / `"_attribution"` key at the top of the JSON (both files already carry a `"version"` and `"note"` key, so this is idiomatic for them).
  - A `resources/ai-content/LICENSE.donor-instagram-agent-skill` file containing the verbatim MIT notice.
  - A `docs/ai-platform/INSTAGRAM_SKILL_ATTRIBUTION.md` crediting the donor and stating what was ported.
  - Each ported PHP service header comment: `Ported from instagram-agent-skill (MIT, (c) 2026 Jake Schincariol) — <original path>`.
- GrowthBoost's own `composer.json` is already `"license": "MIT"`, so the licences are compatible. No copyleft obligation, no source-disclosure obligation.
- The donor is *not* a dependency — no Composer package, no vendored code, no runtime call. The port is a derivative work, which MIT explicitly permits.

### 6.2 Data file conversion notes

| Donor file | Conversion | Pitfalls |
|---|---|---|
| `hooks.json` | Verbatim JSON copy | The `match` values are Python regexes. **They are mostly PCRE-compatible but not guaranteed.** Python `re` and PCRE differ on: inline `(?i)` placement (both OK), `\b` with Unicode (Python 3 `str` is Unicode-aware by default; PCRE needs the `u` modifier or `(*UTF)`), and possessive/lazy quantifier edge cases. **Every one of the 26 `match` regexes must be tested against PHP `preg_match` before use.** Where a regex fails to compile in PCRE, translate it and record the translation. Python's `re.search` finds a match anywhere and `preg_match` behaves the same, so no anchoring change is needed. |
| `slop.json` | Verbatim JSON copy | The 16 `structures[].regex` values use `(?i)` and `(?m)` inline flags — supported by PCRE. The `invisible[].cp` values are Python code-point specs (`"U+200B"` or `"U+E0000-U+E007F"`); PHP needs these parsed to integer ranges — a ~10-line parser, not a data change. The `words[].find` values are plain text matched with `\b` + a whitespace-flexible pattern — the donor builds `\b` + `preg_quote` + `\s+` for spaces; replicate exactly. |
| `rubric.json` | Verbatim JSON copy | Data only, no regexes. `points` sum to 100 — verify after port. |

### 6.3 Config vs code

Every platform-specific constant the donor hardcodes must move to config:

| Constant | Donor value | Where it belongs |
|---|---|---|
| Caption hard limit | 2200 | `config('ai-content.platform_limits.instagram.caption_limit')` |
| Feed truncation point | 125 | `config('ai-content.platform_limits.instagram.feed_truncate_at')` |
| Hashtag cap | 5 | `config('ai-content.platform_limits.instagram.hashtag_limit')` |
| Carousel slides | 6-10, cap 20 | `config('ai-content.platform_limits.instagram.carousel.*')` |
| Story frames | 3-7 | `config('ai-content.platform_limits.instagram.story.*')` |
| Safe zones (1080x1920 y 250-1600; 1080x1350 120px) | as tabled | `config('ai-content.platform_limits.instagram.safe_zones.*')` |
| Default wpm | 165 | `config('ai-content.beats.default_wpm')` |

Each entry carries a `verified_at` date so staleness is visible rather than silent.

---


## 7. Excluded features — and why

These are **deliberate exclusions**, not omissions. Each is either a legal/compliance violation, already covered by existing GrowthBoost architecture, or architecturally wrong for a multi-tenant SaaS.

| # | Donor feature | Decision | Reason |
|---|---|---|---|
| E1 | Auto-posting reels/carousels/stories | **EXCLUDE** | Violates Instagram ToU; account-restriction risk. GrowthBoost's `publish_social_post` (PUBLISH, approval-gated, via the tenant's own OAuth'd account) already covers the legitimate path. The donor agrees: "Nothing gets posted until you say yes." |
| E2 | Auto-commenting / auto-following / engagement pods | **EXCLUDE** | Explicitly prohibited by the donor and by Meta policy. `ig-comment` / `ig-reply` ship as **copy-proposal** tools only. |
| E3 | Automated DMs, cold-outreach sequences, scheduled DM sending | **EXCLUDE** | `ig-dm` says "Never automate outreach DMs, and never use a tool that sends on a schedule to people who did not interact." GrowthBoost's WhatsApp channel is the compliant messaging surface, and it is already governed by `AiGovernanceService` (opt-in, quiet hours, frequency caps, dedupe). |
| E4 | Scraper / browser automation / headless-browser capture for `ig-viral` | **EXCLUDE** | The donor is explicit that it "reads, it does not scrape" and that automated collection at volume is what gets accounts restricted. GrowthBoost has no browser-automation dependency and must not acquire one. The *value* of `ig-viral` is preserved via #20 (formula performance over the tenant's **own** synced content). |
| E5 | A permanent Python microservice to host the 5 scripts | **EXCLUDE** | All 5 are pure functions over a string with only the Python stdlib. Porting to PHP removes an entire runtime, a deployment target, an IPC hop and a language boundary from the hot path. A Python sidecar would also have to be tenant-aware, which the donor's scripts are not. |
| E6 | Calling GPTZero / Originality / Copyleaks / Turnitin APIs | **EXCLUDE** | The donor does not do this and explicitly disclaims the result. Calling them would add cost, a data-processing/DPA question (tenant content leaving the platform), and a false precision the product cannot support. The local heuristics are the honest implementation. |
| E7 | A second social connection registry / per-tenant Instagram credentials | **EXCLUDE** | GrowthBoost has exactly one: `SocialAccount` + `SocialProviderRegistry` + `TokenVault`. The donor has no OAuth at all; adding one would duplicate and fork the security-critical token path. |
| E8 | Writing to `~/.claude/instagram/{voice,swipe,log,plan}.md` | **EXCLUDE** | Server-side filesystem state is not tenant state. These become DB rows (section 8) so they are tenant-scoped, auditable, and survive deployment. |
| E9 | Posting-time optimisation as a primary lever | **DE-PRIORITISE** | The donor itself says the hour "matters far less than the first two seconds" and that day-of-week "shows nothing" in real data. GrowthBoost's `AnalyticsService::getBestPostingTime()` already exists; the audit tool should report it as a *lower*-priority finding, per the donor's own ordering. |
| E10 | Rendering 1080x1350 carousel image files | **DEFER** | Technically feasible (`intervention/image` is already a dependency) but it is a rendering/product-design problem, not a content capability, and it is not required for any of the 21 mapped capabilities. File the rendering as a separate, later milestone. |
| E11 | Instagram **Stories** publishing / sticker placement | **DEFER** | The Graph API's Stories publishing surface for third-party apps is limited and approval-gated. Copy generation ships; publishing does not. |
| E12 | Scraping the tenant's own IG profile to score the rubric | **EXCLUDE** | No profile-read API in the provider set. The rubric scores what GrowthBoost knows and marks the rest `unverifiable` — honest over fabricated. |
| E13 | The donor's `log.md` "which formula did I use" history, auto-written | **RE-INVENT** | GrowthBoost can infer the formula from the post's caption via #20's classifier. Auto-writing a log file is unnecessary; an explicit merchant-entered field is better (and optional). |

---


## 8. Required new components (the minimum viable set)

### 8.1 PHP services (pure, deterministic, unit-testable)

All under `app/Services/AI/Content/` (new namespace, consistent with `app/Services/AI/`):

| Class | Ports | Notes |
|---|---|---|
| `HookScorer` | `hookscore.py` | `score(string $hook): array` returning the donor's `checks` / `overall` / `verdict` / `flags` shape. Also `rank(array $hooks): array`. |
| `BeatSheetService` | `beats.py` | `analyse(string $script, int $wpm = 165, ?int $target = null): array` returning `beats` + `notes` + `total_seconds`. |
| `CaptionLinter` | `caption.py` | `lint(string $caption, int $truncate = 125, array $keywords = []): array` returning the visible window, the 8 checks, and the verdict. |
| `TextHumanizer` | `humanize.py` | `humanize(string $text): array{text, report}` — the 3 passes + structural tells reported not fixed. |
| `HumanScoreDetector` | `detect.py` | `score(string $text): array` — the 5-check panel + `basis: local_heuristics`. |
| `ContentAuditService` | `ig-audit` (new) | Outlier multiple, shares-per-reach, engagement rate over `PostAnalytic`; `unavailable_metrics` list. |
| `ProfileRubricService` | `ig-profile` (new) | 12-item rubric over verifiable tenant data. |
| `HookFormulaLibrary` | `hooks.json` (new) | Loads/caches `resources/ai-content/hooks.json`; exposes `formulas()`, `classify(string $hook)` (uses `classify_order`), `formula(int $id)`. |
| `SlopLexicon` | `slop.json` (new) | Loads/caches `resources/ai-content/slop.json`; parses code-point specs to PCRE ranges. |

All of these are **stateless, side-effect free, and provider-free** — so they are trivially unit-testable with no API key and no database.

### 8.2 Tool layer

- `app/Services/AI/Tools/Concerns/HandlesContentQualityTools.php` — handlers for tools #1-#5, #17.
- `app/Services/AI/Tools/Concerns/RegistersContentQualityTools.php` — registrations.
- `app/Services/AI/Tools/Concerns/HandlesSocialContentTools.php` — handlers for tools #8-#16.
- `app/Services/AI/Tools/Concerns/RegistersSocialContentTools.php` — registrations.
- `app/Services/AI/Tools/Concerns/HandlesSocialAnalyticsTools.php` — handlers for tools #19-#21.
- `app/Services/AI/Tools/Concerns/RegistersSocialAnalyticsTools.php` — registrations.
- `ToolRegistry` gains the three `use` statements and three `register*Tools()` calls in `boot()`.
- `ToolPermission::WORKER_DEFAULTS` gains a `social-content-worker` row (no new permission constants).

### 8.3 Worker

- `app/Workers/AI/SocialContentWorker.php` — extends `App\Workers\AI\AiWorker`, `protected string $type = 'social-content-worker'`. Reads `action` from the event payload and dispatches to the appropriate registry tool. Mirrors `SocialMediaWorker`'s shape exactly (registry-only, never touches Eloquent directly for tenant data).
- `AiOrchestrator::$workerMap` gains the `social-content-worker` entry.
- `AiOrchestrator::resolveWorkerForTask()` gains task types: `social.reel_script`, `social.caption_generate`, `social.carousel_copy`, `social.repurpose`, `social.story_sequence`, `social.comment_draft`, `social.reply_drafts`, `social.dm_draft`, `social.week_plan`.

### 8.4 Data model (minimal)

| Change | Why | Shape |
|---|---|---|
| `business_profiles.brand_voice_profile` (JSON, nullable) | The donor's `voice.md` needs structured fields that `brand_voice` (freeform) does not cover: `positions[]`, `off_limits[]`, `proof[]`, `keyword_cta`, `words_never_say[]`, `swear_level`, `emoji_policy`, `wpm` | JSON column, additive, nullable — existing tenants unaffected |
| `social_posts.formula_id` (int, nullable) + `social_contents.formula_id` (int, nullable) | Lets the merchant record which hook formula a post used (the donor's `log.md`), enabling per-formula performance analysis. Nullable + optional — the classifier (#20) infers it when absent | Additive columns + index |

**No new table is required.** `ContentQualityScore` already exists with the right shape (`overall_score`, `readability_score`, `cta_score`, `hashtag_score`, `emoji_score`, `improvements_made`, `recommendations`, `post_id` FK) and can persist the lint + human-ness results — it currently has no writer, so the integration becomes its first. A `human_score` column and a `checks` JSON column would be needed to hold the donor's richer output.

### 8.5 Config

`config/ai-content.php`:
- `platform_limits` (per platform, with `verified_at` dates) — section 6.3.
- `beats.default_wpm` (165), `beats.hook_window_seconds` (3.0), `beats.max_beat_seconds` (4.0).
- `hook_score.thresholds` (strong 70, ok 50) and `human_score.thresholds` (pass 70, review 50).
- `paths.hooks` / `paths.slop` -> `resource_path('ai-content/...')`.

---


## 9. Recommended implementation sequence

Small, reviewable steps. Each ends green (tests pass) and is independently revertable. **Do not start before this report is accepted.**

### Step 0 — Pre-flight (no behaviour change)
1. Copy `hooks.json` + `slop.json` into `resources/ai-content/` with the MIT notice and `_attribution` keys.
2. Add `resources/ai-content/LICENSE.donor-instagram-agent-skill` (verbatim MIT).
3. Add `config/ai-content.php` with all platform limits + `verified_at` dates.
4. Add `docs/ai-platform/INSTAGRAM_SKILL_ATTRIBUTION.md`.
5. **Golden-vector capture:** write a throwaway script that runs each of the 5 donor Python scripts over a fixture corpus and dumps JSON to `tests/Fixtures/ai-content/golden/*.json`. This is the oracle for Step 1.
   - Requires Python 3 on the build machine. If unavailable, the port proceeds but the golden test is limited to hand-written expectations — **and this must be recorded as a known limitation.**

### Step 1 — Deterministic services (no tools yet)
6. `SlopLexicon` + `HookFormulaLibrary` (loaders) + their unit tests.
7. `HookScorer` + golden test.
8. `BeatSheetService` + golden test.
9. `CaptionLinter` + golden test.
10. `TextHumanizer` + golden test.
11. `HumanScoreDetector` + golden test.
12. **Regex compatibility pass:** all 26 `hooks.json` `match` regexes + all 16 `slop.json` `structures[].regex` verified under PCRE. Record any translation in a comment next to the data.

### Step 2 — First tools (read-only, zero side effects)
13. `HandlesContentQualityTools` + `RegistersContentQualityTools` for tools #1-#5.
14. Wire into `ToolRegistry::boot()`; add `social-content-worker` to `ToolPermission::WORKER_DEFAULTS`.
15. `tests/Feature/AiContentQualityToolsTest.php`: permission denial for a worker without `READ_SOCIAL`; tenant isolation (a tool that touches tenant data must reject a foreign id); the `ToolResult` envelope shape; `ai_tool_executions` row written.
16. Update `docs/ai-platform/TOOL_CATALOG.md` (63 -> 68 tools).

### Step 3 — Brand voice
17. Migration: `business_profiles.brand_voice_profile` JSON nullable.
18. `get_brand_voice` tool (#17) + `BusinessProfile` cast.
19. `tests/Feature/AiBrandVoiceTest.php`.

### Step 4 — Generative capabilities
20. Fix B1 (`use App\Models\User;` in `TenantAIContextBuilder`) — required before the grounding path is used.
21. `SocialContentWorker` + `AiOrchestrator` wiring.
22. `HandlesSocialContentTools` / `RegistersSocialContentTools` for tools #8-#16.
23. **Number-fabrication guard** (R5): a `NumberGroundingGuard` that replaces any number not traceable to tenant data with `{{your number}}` and flags it. Test with a deliberately hallucinating provider double.
24. `tests/Feature/AiSocialContentToolsTest.php`.

### Step 5 — Analytics
25. `ContentAuditService` + `ProfileRubricService`.
26. `HandlesSocialAnalyticsTools` / `RegistersSocialAnalyticsTools` for tools #19-#21.
27. Migration: `formula_id` columns.
28. `tests/Feature/AiSocialAnalyticsToolsTest.php` — including the **unavailable-metrics** contract (the tool must return `null` for hold-at-3s etc., never a guess).

### Step 6 — Surface + docs
29. `AiAssistantController::intentMap` — add intents (`reel`, `hook`, `caption`, `carousel`, `humanize`, `repurpose`) routing to the new task types.
30. `docs/ai-platform/TOOL_CATALOG.md`, `SECURITY_MODEL.md`, `IMPLEMENTATION_STATUS.md` updates.
31. Full test-suite run.

### Step 7 — Optional follow-ups (not in the critical path)
32. Carousel image rendering (`intervention/image`) — section 8 / E10.
33. Meta Insights API extension for hold-at-3s / watch time / non-follower reach — needs the app's Insights permissions confirmed.
34. Merchant-facing UI for `brand_voice_profile`.

---


## 10. Latent bugs found during the audit (host code, pre-existing)

These are **not** caused by this integration, but the new tools would sit on top of them. Every claim below was **verified against the source during this audit** (not inferred).

| # | Location | Issue | Impact | Recommendation |
|---|---|---|---|---|
| B1 | `app/Services/AI/TenantAIContextBuilder.php` | `getTopCustomers()` (line 158) calls `User::where(...)` but the file's `use` block imports only `AiMemoryEntry`, `Tenant`, `Carbon`, `Cache`, `Collection` — **no `App\Models\User`**. Namespace is `App\Services\AI`, and there is no `app/Services/AI/User.php` (verified) | `Class "App\Services\AI\User" not found` — a fatal, not a warning. This service is a prime target for the new brand-voice grounding, so it would be hit immediately. | **Fix before Step 4** — add `use App\Models\User;`. |
| B2 | `app/AI/Workers/ContentOptimizationWorker.php` | `optimizeContent(Content $content, $businessProfile, ?Product $product)` (line 54) reads `$payload['platform']` at line 57, but **`$payload` is not a parameter and not in scope** (the only `$payload` in the class is the `execute(array $payload)` local, a different scope) | Fatal `Undefined variable $payload` on every optimization run. The worker is entirely non-functional. | Legacy path (`app/AI/`). Do not use. **Do not reuse this class** for the new work — build the new `SocialContentWorker` on `AiWorker` + `ToolRegistry` instead. |
| B3 | `app/AI/Workers/SocialOptimizationWorker.php` | `optimizeForInstagram()` (line 69) calls `$this->generateHashtags($product, $career)` but `$career` is **never defined in the method**; the callee's signature (line 182) is `generateHashtags(Product $product, array $intelligence)` — a mismatched parameter name | Fatal `Undefined variable $career` on every Instagram optimization. | As B2 — legacy path, do not use or reuse. |
| B4 | `app/Models/Content.php` + `database/migrations/2023_12_14_122410_create_contents_table.php` | The `contents` table has **no `tenant_id` column** (verified: 0 occurrences in the create migration; no later migration adds one), yet `ContentOptimizationWorker::execute()` does `Content::where('tenant_id', $tenantId)->find($contentId)` | Tenant filtering on `contents` cannot work on base installs — the query would fail or ignore the filter. `Tenant::getHealthScoreAttribute()` already guards this with `Schema::hasColumn('contents','tenant_id')`, which confirms the column is optional/absent by design. | The new content tools must **not** use the `contents` table for tenant-scoped reads. Use `SocialContent` / `SocialPost` / `Product` (all tenant-scoped). Making `contents` tenant-scoped is a separate migration + backfill project. |
| B5 | `app/Services/AI/Workers/SmoWorker.php` (legacy namespace `App\Services\AI\Workers`) | `optimizeCaptions()` (line 63) does `SocialPost::where('user_id', $tenant->users()->first()?->id)->get()` — scoped to the tenant's **first user**, not the tenant | A tenant with multiple users gets only the first user's posts; posts from other users of the same tenant are invisible. Not a cross-tenant leak, but a correctness bug. | Legacy path; do not use. The canonical `App\Workers\AI\SmoWorker` is the one to build on. |

**B1 and B4 directly affect this integration** and should be fixed before Step 4 respectively. B2, B3, B5 are latent in the documented-dead legacy code (`AI_WORKFORCE_AUDIT_REPORT.md` §A row 19 classifies `app/AI/` as "DUPLICATE — preserved untouched") and can be left alone or fixed opportunistically.

### Corrections to earlier drafts of this audit
For transparency, two candidate findings were raised and then **disproven** during verification:
- *"`app/AI/Orchestrator/AIOrchestrator.php` is missing a `Log` import."* — **Not a bug.** Laravel's `Facade::defaultAliases()` includes `'Log' => Log::class` (verified in `vendor/laravel/framework/src/Illuminate/Support/Facades/Facade.php:294`), and `config/app.php` merges `Facade::defaultAliases()`. The global `Log` alias resolves.
- *"`TenantAIContextBuilder::getMemoryEntries()` queries a non-existent `expires_at` column."* — **Not a bug.** `ai_memory_entries` **does** have `expires_at` (nullable) alongside `ttl_days` (verified in `2026_08_08_100000_create_ai_growth_intelligence_tables.php:185-186`).

---


## 11. Verification plan

| Layer | Method |
|---|---|
| Algorithm fidelity | Golden-vector tests vs the donor's Python output (Step 0.5) |
| Regex portability | Explicit test iterating all 26 `hooks.json` `match` + 16 `slop.json` `structures[].regex`, asserting `preg_match` does not warn and returns the expected classification |
| Tool contract | `ToolResult` envelope shape; `UNKNOWN_TOOL` / `PERMISSION_DENIED` / `INVALID_INPUT` paths; approval path for any non-READ risk |
| Tenant isolation | Two-tenant feature test per tool that touches tenant data (mirrors `AiToolRegistryTest` and `AiTenantIsolationTest` patterns) |
| Audit trail | Assert an `ai_tool_executions` row per call, with `arguments_hash` present and no raw text in `arguments_reference` |
| Provider failures | Provider double that throws -> tool returns a normalized error, never a raw exception; no partial writes |
| No-fabrication | A provider double that returns invented numbers -> the guard replaces them with `{{your number}}` and flags them |
| Honesty of metrics | Audit tool returns `null` + `unavailable_metrics` for hold-at-3s / watch time / non-follower reach / follows per reach |
| Regression | Full `php artisan test` green before and after every step |

Run the suite with: `php artisan test` (PHPUnit 10, `phpunit.xml` already sets `DB_DATABASE=growthboost_test`, `QUEUE_CONNECTION=sync`, provider keys blanked). **No provider key is needed for Step 1** — the deterministic tools are provider-free by design.

---

## 12. Open questions for the owner

1. **Which platform first?** The donor is Instagram-centric. TikTok copy-format parity is partial (`MAX_PAGE_SIZE=20`, public videos only, unaudited apps see only the developer's own videos). Recommend: Instagram + generic first; TikTok after the app is audited.
2. **Do we want the donor's `detect` score surfaced in the merchant UI at all?** The donor is emphatic that it is not a detector verdict. If the UI shows a number, it must be labelled as a local heuristic, never "AI detection %".
3. **Do we invest in extending the Meta Insights fetch** (hold-at-3s, watch time, non-follower reach, follows)? This is the difference between a real `/ig-audit` and a partial one. It needs the Meta app's Insights permissions confirmed, and it is a separate workstream.
4. **Brand-voice UI:** should `brand_voice_profile` be merchant-editable in the existing brand settings screen, or AI-initialised from the tenant's existing published posts? The donor suggests the latter ("send me three of your own reels and say write my voice.md from these") — GrowthBoost already has the tenant's own synced captions, so this is feasible and needs no new input from the merchant.
5. **`ContentQualityScore` writer:** should the lint/human-ness results persist per post (making it a real quality history), or stay ephemeral? The table exists and is empty; persisting gives the audit tool a historical baseline.

---

## 13. Final recommendation

**Proceed, in this order:**

1. **Steps 0-2** (deterministic services + first 5 read-only tools). Highest value, zero compliance risk, no provider cost, fully testable. Independently shippable.
2. **Step 3** (brand voice) — small, additive, and it makes every later generative tool materially better.
3. **Steps 4-5** (generative + analytics) — these are where the provider and the metrics gaps bite; do them after the deterministic layer has proven the port is faithful.
4. **Fix B1 now** (missing `User` import) and **avoid B2/B3/B4** (never build on `app/AI/Workers/` or the `contents` table).

**Do not:** add a Python service, add a scraper, add auto-posting/DM/commenting, add a second social connection registry, or hardcode any Instagram platform limit in PHP.

