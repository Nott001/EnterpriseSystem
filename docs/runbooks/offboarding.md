# Offboarding runbook

> Remove access promptly and handle the person's data lawfully. Owner: {{SECURITY_OWNER}}; DPO consulted when
> personal data is affected. Implements **OPS-03**, **AC-07**, **AUTH-07**.

## 1. Before the last day

- HR sets the separation date and reason on the employee record. Payroll completes final pay per the payroll process.
- Identify accounts, sessions, roles, terminals, devices, keys and shared credentials to revoke.
- Plan any handover of duties; do not share the leaver's password or MFA.

## 2. On separation (same transaction where possible)

1. Set the employee as separated (`date_separated`, `separation_reason`, `status`).
2. Disable the linked user account; revoke all sessions and any API/service access (OPS-03).
3. Remove role assignments and terminal assignments; remove from distribution lists and shared drives.
4. Revoke devices, VPN, cloud and third-party access; rotate any shared secret the person knew.
5. Recover company devices and physical access items; wipe or reissue per policy.
6. If the person was a DPO or held `privacy.manage`, transfer privacy duties and update contacts.

## 3. Data handling after separation

- The employee record is **blocked** after `employees.block` (1095 days) and anonymised after
  `employees.master` (3650 days) — **[confirm]** with the DPO.
- Payroll records are retained for the statutory period on the legal-obligation basis; names are anonymised only
  after `payroll.records` ends.
- The account follows `identity.accounts` (1095 days after disablement for a separated employee).
- Place a legal hold if there is litigation, an investigation or a DSAR, so nothing is disposed of.
- Do not delete records through the API; the retention job is the only disposal path.

## 4. Verify

- [ ] Account disabled, sessions revoked, MFA reset.
- [ ] Roles and terminal assignments removed.
- [ ] Devices, keys and third-party access returned or revoked.
- [ ] Shared secrets rotated.
- [ ] Employee linked and separated; privacy duties reassigned if needed.
- [ ] Access review updated; evidence kept.

## 5. Record

Log the offboarding in the ticket system with the date, items revoked and evidence. Update the quarterly access
review. If the person had access to SPI, confirm no unauthorised copy remains and consider a PIA/ROPA update.

## 6. Emergency removal

For immediate risk, disable the account and revoke sessions first, then complete the rest and document why. Treat
suspected data theft as a security incident ([incident-response.md](incident-response.md)).
