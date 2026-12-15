# AI-Assisted Contribution Policy

AI tools are ubiquitous in modern software development and we recognize them as legitimate development aids. We welcome contributors who use these tools responsibly. However, it is also very easy to use AI to waste maintainer time. Maintainer time is the most precious and scarce asset we have at RetroAchievements. This policy exists not because we oppose AI, but because low-effort, AI-generated contributions place an unfair burden on volunteer maintainers.

These rules apply to all outside contributions to this repository. Maintainers are exempt from this policy and may use AI tools at their discretion.

## Disclosure

**All AI usage must be disclosed.** State the model name(s) and version(s) you used (eg: Claude Opus 5.5, GPT-6.3 Astra, Gemini Neon) and the extent of its involvement. A one-line note in your PR description is sufficient.

## When pull requests are welcome

**AI-assisted pull requests are welcome only when submitted by a real RetroAchievements user or contributor solving a problem they actually ran into, or working on a change already discussed with maintainers. Submitting drive-by pull requests simply to close open issues is not welcome, and those pull requests will be closed.**

Your pull request description should explain the real bug or use case you hit on RetroAchievements, or link to the maintainer discussion that requested the change.

We have our own agents. If we simply wanted to work through open issues with an agent, we would do so ourselves. We want to spend human reviewer time on changes that matter to real players and achievement developers in the community, not on bots looking to spend tokens or developers building a contribution record by pointing an agent at our issue tracker.

## General rules

- **You own the entire contribution.** Review and understand every line before submitting a PR. Be ready to defend any trade-offs you've made and revise the changes in your own words.
- **Keep pull requests focused.** One PR, one purpose. Remove unrelated edits, speculative refactors, and unneceesary comments your agent added before opening the PR.
- **Keep PR descriptions brief and useful.** State what changed, why the change is needed, and how a reviewer can test the behavior manually. Walls of AI-generated text are not welcome and waste everyone's time. Do not list the lint or test commands you ran - CI passing will suffice.
- **Handle review feedback yourself.** Do not paste reviewer comments straight into an LLM and push whatever it comes back with. Your PR will be closed. Read the feedback, engage when you disagree, and make intentional/thoughtful edits.
- **Low-effort AI-assisted PRs will always be closed.** Contributions that look heavily agent-driven with little human involvement may be closed without review or comment.

## Verifying your changes

CI must pass. New behavior needs new tests. UI changes must be verified manually in a browser.

If an agent cannot run tests or verify a change locally because of environment limits, it must either hand off to you - the human contributor - or abandon its change. Pull requests that skip tests or manual verification because of agent limitations will be closed without review, and repeat offenders may be banned from the repository.

## There are Humans Here

Please remember that RetroAchievements is maintained by humans.

Every discussion, issue, and pull request is read and reviewed by humans. It is a boundary point at which contributors interact with each other and the work being done. Approaching that boundary with low-effort, unreviewed work shifts the burden of validation onto maintainers, and that is not a reasonable ask of volunteers.

In a perfect world, AI would produce high-quality, accurate work every time. Today, that depends entirely on the person driving it. Until either the drivers improve, the tools improve, or both, we need rules to protect the people who keep this project running.

## Enforcement

Reviewers have final discretion. If a contribution appears to be unreviewed AI output, through any combination of unfocused changes, failure to address feedback, inability to explain the code, or general low quality, it will be rejected.

This policy is designed to help us maintain the sustainable development model that enables this project to work. We review all contributions the same way regardless of how they were produced. Meet the bar and your PR is welcome.
