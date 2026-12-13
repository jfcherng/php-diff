## v7.0.4

- Speed up character-level HTML rendering of CJK and general text by diffing raw UTF-8 bytes instead of decoding lines into UTF-32, still producing byte-identical output.
- Remove the `php-mb-string` dependency and replace the `Utf32` utility with the new `Utf8` helper.
- Skip regular expressions when testing single-byte word glues.
- Raise `php-sequence-matcher` to 5.0.3, restoring line diff speed for mostly identical files with unique lines.
- Note: `LineRendererInterface::render()` now takes and returns `string` instead of `MbString`.

## v7.0.3

- Speed up diffing and character-level HTML rendering of mostly identical lines (the common real-world case) while preserving byte-identical output.
- Raise performance dependencies to `php-mb-string` 2.0.3 and `php-sequence-matcher` 5.0.2.

## v7.0.2

- Improve diff performance for repeated lines and character-level HTML rendering while preserving byte-identical output.
- Raise performance dependencies to `php-mb-string` 2.0.2 and `php-sequence-matcher` 5.0.1.

## v7.0.1

- Fix comparing numeric strings (e.g. `'0'` vs `'00000'`) producing an empty diff ([#94](https://github.com/jfcherng/php-diff/issues/94)).

## v7.0.0

There is no new features in this major release.
The main focus is to modernize the codebase and improve type safety.

- The minimum supported PHP version is now **8.3**.
- Introduce `DifferOptions` value object.
- Introduce `RendererOptions` value object.
