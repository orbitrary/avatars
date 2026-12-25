# Before production

- Choose the public domain and set [`ANALEMMA_PUBLIC_URL`](Web-service.md#public-address). Choose persistent storage for settings, SQLite and customized mail templates. Test restoring a backup and size the cache and PHP worker pool for the host.
- Configure [email delivery](Web-service.md#confirmation-mail) before opening registration to the public. Check delivery and the confirmation link on a real mailbox in each supported language.
- Register the [Authentik provider](Web-service.md#authentik) on staging. Test a verified administrator, a user without a verified claim, a changed provider address and a local sign-in while the provider is unavailable.
- Register `Analemma` with the [update feed](Web-service.md#check-for-updates), publish the `dev` channel and check the response for `Analemma__v0.2.0-dev` from the footer. Set `ANALEMMA_UPDATE_URL=` to disable requests until the entry is ready.
