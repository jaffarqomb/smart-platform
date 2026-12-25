---
description: Build, test and review one feature
argument-hint: <feature name>
---

Feature: $ARGUMENTS

1. Create a branch for this feature from main.
2. Use the builder agent to build it.
3. Use the tester agent to check it. If tests fail, send the failures back
   to the builder, at most twice. Then stop and tell me.
4. Commit, then use the reviewer agent.
5. Show me the verdict and stop. Do not merge or deploy.
