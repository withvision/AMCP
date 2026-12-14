# Contributing to Audisto MCP Server

Thanks for your interest. Contributions are welcome — with a few ground rules so the project stays maintainable.

## Do you want help?

**Yes.** Bug reports, clear feature ideas, docs improvements, and focused PRs help a lot.

## Preferred workflow

1. **Open an issue first** for bugs, ideas, or larger changes. Describe the problem, your environment (PHP version, client: Claude / ChatGPT / OpenCode / …), and what you expected.
2. **Pull requests** are fine when they fix a discussed issue or a small, obvious bug. Please keep PRs focused (one topic).
3. For security-sensitive findings, prefer email via [DLx-Media.com](https://dlx-media.com) rather than a public issue.

## Please avoid

- **Unsolicited mass PRs** (especially auto-generated “AI fix everything” diffs) without a prior issue.
- Drive-by refactors that rewrite large parts of the codebase without discussion.
- Committing secrets (`config.php`, tokens, Audisto credentials).

## Technical notes

- PHP **8.2+**, no Composer on the server.
- Keep the product **read-only** toward Audisto (GET-only tools).
- If you touch user-facing docs, update **both** [README.md](../README.md) and [README_DE.md](../README_DE.md) when the change is visible on the landing page. Deep technical detail lives in [README_tech.md](../README_tech.md).

## Questions

- GitHub: [withvision/AMCP](https://github.com/withvision/AMCP)
- Contact: [DLx-Media.com](https://dlx-media.com)

By contributing you agree that your contributions are licensed under the same **MIT** license as this repository.
