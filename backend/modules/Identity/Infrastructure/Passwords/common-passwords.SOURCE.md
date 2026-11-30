# common-passwords.txt — source

- **Source:** SecLists `Passwords/Common-Credentials/100k-most-used-passwords-NCSC.txt` (the UK NCSC list of the 100,000 most used passwords from breach data).
- **Repository:** https://github.com/danielmiessler/SecLists at commit `1a7bb9127eca9e6ff2fc0301c597fe6e16a0cb56`.
- **Licence:** MIT, Copyright (c) 2018 Daniel Miessler.
- **Source file SHA-256:** `c2e5696882c603b76bb67a47ee970897e5a76fc4c3f5547abe3d0ca340c576e0` (99,840 lines).
- **Filter (ADR 017):**
  1. Decode hashcat `$HEX[...]` entries.
  2. Apply Unicode NFKC normalisation and lowercase.
  3. Keep entries of 12 to 128 characters; shorter ones already fail the length rule.
  4. Deduplicate and sort.
- **Result:** 1195 entries, one per line, UTF-8, LF line endings. Includes `password1234` (Spec 05 §7).

To refresh the list, download the file at a newer commit, apply the same filter, update this note and rerun the Identity tests.
