# EN Gravity Forms Tweaks

Shared Gravity Forms fixes for the application forms, moved out of the Educated Nannies theme's `functions.php` so every site runs the same code:

- Turns off the GP Advanced Save & Continue "save your progress?" prompt on every form (`gpasc_visitor_prompt_enabled`). Advanced Save & Continue has no setting for this, only the filter. EN Application Resume also turns it off on its own forms, so this is a site-wide preference for other auto-save forms.
- Conversational Forms fix: re-syncs the Next button after conditional logic changes. Verified against Gravity Forms 3.2.3.1 / Conversational Forms 1.8.0; re-check after updates.
- US state names as two-letter abbreviations in address fields.
- Deletes Gravity Forms uploads older than 5 days (gives Zapier time to copy them to Google Drive first).
- Turns on the Gravity Forms cache buster.
- Secure PDF download for admins: `/wp-json/secure-pdf/v1/get?entry_id=123&name=Jane%20Doe`. Uses the entry's form's first active Gravity PDF template (or `&pdf_id=`).

## Installing and updating

Keep a clone of this repo outside the web folder and install tagged versions with `deploy.sh`:

```bash
git clone git@github.com:saltlucas/en-gf-tweaks.git ~/private/en-gf-tweaks
cd ~/private/en-gf-tweaks
WP_PATH=/path/to/site ./deploy.sh v0.1.0
wp plugin activate en-gf-tweaks --path=/path/to/site
```

To release: bump `Version:` in `en-gf-tweaks.php`, commit, `git tag vX.Y.Z && git push && git push --tags`, then `./deploy.sh vX.Y.Z` on each site.

Before activating on a site, remove the same code from its theme's `functions.php`. The secure PDF route can only be registered once.
