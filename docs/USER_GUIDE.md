# Staff handover guide

## Signing in
Open the school website address and sign in. If you belong to several schools you will be asked which one to open. Use **Forgot your password?** to reset.

## First-time setup (school administrator)
1. **School settings** — name, short name, logo, brand colour, and the *guardian policy* (maximum active guardians per student, default 4, or unlimited).
2. **Academic structure → Sessions & terms** — add the session (e.g. 2026/2027), its terms, then *Make current*.
3. **Classes & arms** — add classes in teaching order (the *Order* number decides the "next" class when promoting), then arms (A, B…).
4. **Subjects**, **Departments & staff categories** as needed.
5. **Users & roles** — add colleagues and give each the least access they need (Registrar, HR / Staff manager, Teacher, Viewer or your own roles).
6. **Custom fields** (optional) — add extra student/staff information such as "Blood group" without any programming.

## Everyday tasks
| Task | Where |
|---|---|
| Register a student | Students → Register student (admission number auto-generates if left blank) |
| Add many students | Imports → New import → download template → upload → review → Import |
| Add / change a guardian | Student profile → Guardians tab → Add guardian (link an existing guardian or create one) |
| Move a student to another class/arm | Student profile → Class history → Move class / arm (the old placement is kept) |
| Promote a class at year end | Students → Promote → choose class/destination → Preview → Confirm |
| Withdraw / graduate a student | Student profile → Change status (reason required) |
| Staff job change or resignation | Staff profile → Employment → Update employment (history is kept) |
| Upload a staff certificate | Staff profile → Qualifications & documents → Upload (private) |
| Download a list | Students / Guardians / Staff → Export CSV |

## Guardian limit
A student can have up to the school's limit of *active* guardians. Unlinking a guardian frees a place; the record stays for history.
If the limit is reached, someone holding the **Exceed guardian limit** permission may add one more but **must enter a reason**; it is recorded in the audit log with their name.

## Imports
CSV only (Excel: *File → Save As → CSV UTF-8*). Required columns: `first_name`, `last_name`. Class/arm/session names must match your Academic structure exactly.
The preview tells you which rows have problems and why; **nothing is saved until you press Import**. Rows that clash with an existing admission number are rejected — existing students are never overwritten. Download the error report, fix the rows and import again.

## Deactivating things
Classes, arms, subjects, custom fields and members are *deactivated*, not deleted, so history stays intact. Deactivating a custom field hides it from forms but keeps what was saved.

## If something looks wrong
The **Audit log** shows who did what and when. For access problems check **Users & roles** (is the person active, do their roles include the permission?).

## For platform operators
See `docs/PLATFORM_CONSOLE.md`. Quick tasks: **Add school** (invitation emailed, no password shown) · **School directory → school → Administrators & access** to invite, replace or recover an administrator · **Lifecycle buttons** to activate, suspend, archive or restore (reason + your password) · **Support session** to look at a school read-only for a stated purpose · **Audit log** to see who did what · **Health & backups** to record each backup you take.

## Help & support (school users)
Every school user has **Help & support** in the sidebar to ask the platform team a question. Replies appear in the same thread; internal staff notes are never shown to the school.
