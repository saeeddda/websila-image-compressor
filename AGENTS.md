# AGENTS.md — AI working rules

This is the **mother file** for AI assistants working on **Websila Image Compressor**.

## Mandatory workflow

1. **Before coding:** Carefully read everything under [`.ai/`](.ai/), starting with:
   - [`.ai/PROJECT.md`](.ai/PROJECT.md) — goals and scope
   - [`.ai/CONVENTIONS.md`](.ai/CONVENTIONS.md) — coding rules
   - Then open the docs that match the task ([ARCHITECTURE](.ai/ARCHITECTURE.md), [CLASSES](.ai/CLASSES.md), [PAGES](.ai/PAGES.md), etc.)

2. **After every implementation or meaningful change:** Update this file’s **Last sync** section (date/time, author, short summary of what changed).

3. **TODO tracking:** When a feature or requirement is completed, mark it with `[x]` in [`.ai/TODO.md`](.ai/TODO.md).

4. **Changelog:** After every project change, append an entry to [`.ai/CHANGES.md`](.ai/CHANGES.md) that includes:
   - Date and time of the change
   - Author (person who made the change)
   - Suitable title for create / edit / delete of a file or feature
   - Short explanation

## Knowledge index

| File | Use when |
|------|----------|
| [PROJECT.md](.ai/PROJECT.md) | Orienting on purpose, stack, scope |
| [ARCHITECTURE.md](.ai/ARCHITECTURE.md) | Layers, hooks, pipelines, invariants |
| [CLASSES.md](.ai/CLASSES.md) | Class responsibilities / where to put logic |
| [PAGES.md](.ai/PAGES.md) | Admin pages or adding a new page |
| [CONVENTIONS.md](.ai/CONVENTIONS.md) | Naming, WP, pipeline, AI workflow rules |
| [TODO.md](.ai/TODO.md) | Planned vs done work |
| [CHANGES.md](.ai/CHANGES.md) | History of changes |
| [FEATURES.md](.ai/FEATURES.md) | Capability list / competitor comparison |
| [REQUIREMENTS.md](.ai/REQUIREMENTS.md) | Original product pipeline spec |
| [FAQ.md](.ai/FAQ.md) | Behavior Q&A |

## Last sync

- **When:** 2026-09-05 14:10
- **Author:** Saeed Noori
- **Summary:** Fixed hidden pipeline/queue bugs: PNG→JPEG and delete-original now retarget attachments, Action Scheduler actually runs, watermark composites via GD/Imagick, auto thumbnail regen no longer no-ops, plus sideload, EXIF double-encode, duplicates, stale queue rows, logs, and uninstall leftovers.
