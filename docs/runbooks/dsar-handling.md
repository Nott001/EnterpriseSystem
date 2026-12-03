# DSAR handling runbook

> For data-subject requests received through any channel. The DPO owns the process; this is not legal advice.
> Templates: [`dsar-outcome-letter`](../privacy/templates/dsar-outcome-letter.md). Field detail:
> [`data-inventory.md`](../privacy/data-inventory.md).

## 1. Intake

1. Log the request in `/privacy/dsars`: requester name and contact (encrypted), type (access/portability,
   correction, objection, erasure/blocking, withdrawal of consent), received date, linked employee or user if known,
   and notes.
2. The due date is set automatically: received date plus `privacy.dsar_due_working_days` **working days**
   (default 15, Monday–Friday, Asia/Manila). Holidays are not counted; extend once with a reason if needed.
3. Attach identity proof and correspondence as encrypted attachments (JPEG/PNG/WebP/PDF, ≤ 5 MB). Never attach
   another person's data.

## 2. Verify identity

- Verify the requester's identity (and authority if acting for someone) before disclosing or changing anything.
- Mark the DSAR **verified**. Export, anonymise and close require verified or later.
- If identity cannot be verified, record why and close as denied with the legal basis.

## 3. Handle by type

### Access / portability
1. Run the export (`POST /privacy/dsars/{id}/export`, re-auth). A queued job builds an AES-256 ZIP with
   `manifest.json`, `<module>.json` and one CSV per dataset.
2. The bundle contains the subject's own data from every module and **not** other people's data. Audit entries show
   other actors as role only; customer discount references are not linked to people and are excluded.
3. The passphrase is shown **once** in the ready response and is not stored. Hand the file and the passphrase to
   the subject on **separate channels**.
4. The file is owner-only and expires after 24 hours. Record the `exported` event with category counts.

### Correction
1. Open the linked employee edit form with `?dsar={ulid}`; the form sends the DSAR reference as the audit reason.
2. Confirm the change and record a `correction_opened` event with the fields corrected (no values in the audit
   reason beyond what is needed).

### Erasure / blocking
1. Run the anonymiser (`POST /privacy/dsars/{id}/anonymize`, re-auth, `Idempotency-Key`).
2. The plan lists each category as **erase**, **block** (retention running, with basis and end date) or **held**
   (legal hold). A legal hold turns the whole request into held; nothing changes.
3. Erased data is irreversibly anonymised; blocked data is restricted to `privacy.manage` and disposed of when
   retention ends. Verify the outcome summary.

### Objection / withdrawal of consent
- Record the objection and its scope. For the photo, withdrawal deletes the photo and records the event; the person
  must give consent again before a new photo is uploaded.

## 4. Outcome and close

1. Review the `outcome_summary`: categories, outcome, basis and retention end.
2. Render the outcome letter in the browser and send it through a verified channel.
3. Close the DSAR with the outcome; a denial needs a `legal_basis_note`.
4. Tell the requester how to seek review or contact the NPC.

## 5. Records and timing

- Every action is audited without personal data in the changes.
- Keep the DSAR and attachments for 1825 days after closure, then the retention job deletes them.
- Watch the due and overdue counts in the Privacy Center; the DPO extends once with a reason if needed.

## 6. Do not

- Do not include another subject's data in a bundle or letter.
- Do not store the ZIP passphrase or send it with the file.
- Do not hard-delete retained or held data.
- Do not disclose SPI without verifying identity and authority.
