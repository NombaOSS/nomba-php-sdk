# Nomba PHP SDK

A PHP SDK for Nomba's APIs, to help developers get to work quickly.

## Ground rules

1. **Write code with `ponytail`.** Invoke the `ponytail` skill for every coding task (writing, refactoring, fixing, choosing dependencies). Prefer the simplest solution that works: stdlib and native features first, no speculative abstractions.
2. **Review and test with `code-review`.** Invoke the `code-review` skill to review changes and to write tests. Do not consider work finished until it has been reviewed and tested this way.
3. **Follow the Nomba documentation exactly.** Endpoints, HTTP methods, request and response fields, field names, types, required/optional flags, headers, auth flows, and error formats must match the official Nomba API docs. Do not guess, infer, or invent API behavior. If the docs are unclear or silent, ask instead of assuming.
4. **Consult the local docs first.** An offline copy of the Nomba docs lives at `../../local_documentation` (`/Users/nombauser/Workspace/local_documentation`). Read it before going online. If it looks wrong or incomplete, check the live docs and update the local copy if they have changed. Where testing has shown the documented behaviour is wrong, this SDK's tested behaviour is the source of truth: fix the local page and log it in `CORRECTIONS.md`.
