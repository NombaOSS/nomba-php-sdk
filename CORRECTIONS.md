# API Documentation Corrections

This file tracks discrepancies between the official Nomba API documentation and the tested behavior of this
SDK, following the convention set by `nomba-node-sdk/CORRECTIONS.md`.

## Format

Each entry should include:
- **Endpoint/Feature**: The API endpoint or feature affected
- **Documentation States**: What the official docs say
- **Actual Behavior**: What testing (here, or in nomba-node-sdk) revealed
- **Date Verified**: When this was confirmed
- **SDK Handling**: How this SDK handles the discrepancy

---

## Known Discrepancies

### Cable TV customer lookup path

**Endpoint**: Cable TV smartcard/customer lookup (v1)

**Documentation States**: Unclear; this SDK originally guessed `/v1/bill/cabletv/lookup`.

**Actual Behavior**: `nomba-node-sdk`'s tested `CableService` (`src/services/v1/cable/cable.service.ts`) calls
`GET /v1/bill/cable/lookup` (no "tv" in the path segment), distinct from `/v1/bill/cableTvProduct` (plan
listing) and `/v2/bill/cabletv` (v2 payment).

**Date Verified**: 2026-10-12 (carried over from the Node SDK's already-tested implementation)

**SDK Handling**: `Nomba\Bills\V1\BillCable::lookupCustomer` calls `/v1/bill/cable/lookup`, matching
nomba-node-sdk.

---

### V2 bill payments: code "00" vs "200"

**Endpoint**: `/v2/bill/electricity`, `/v2/bill/cabletv`, `/v2/bill/betting`, `/v2/bill/topup`, `/v2/bill/data`

**Documentation States**:
- V2 API Reference: success code is `"200"`.
- V2 guides (electricity, cable, betting): show success code as `"00"`.

**Actual Behavior**: nomba-node-sdk's sandbox testing (2026-09-29) returned code `"200"` with status
`"SUCCESS"`.

**SDK Handling**: `Nomba\Bills\V2\{Electricity,Cable,Betting}` and `Nomba\AirtimeData\V2\{Airtime,Data}` accept both `"00"` and `"200"`
as success codes, and `"201"` is classified as pending via `Outcome::settle`, matching nomba-node-sdk's
`OutcomeTable`.

---

### Idempotency: X-Idempotent-key header vs merchantTxRef

**Endpoint**: All v2 transfers and bill payments (electricity, cable, betting, airtime, data)

**Actual Behavior**: nomba-node-sdk's sandbox testing (2026-09-22) found the `X-Idempotent-key` header does
not deduplicate retried transfers or bill payments; real idempotency is via `merchantTxRef` in the request
body. nomba-node-sdk's HTTP client therefore does not send that header at all for these endpoints.

**SDK Handling**: This PHP SDK still sends `X-Idempotent-key` (set from `merchantTxRef` by default) on every
mutating call, inherited from before this correction was known. It is sent in addition to `merchantTxRef`, so
it is redundant rather than harmful, but does not match nomba-node-sdk's header-free behavior. **Not yet
fixed** — tracked here so a future pass can decide whether to drop the header outright or keep it for any
endpoints that do honor it.

---

_Add new entries above this line_
