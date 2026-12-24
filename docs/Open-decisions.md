# Open decisions

- Choose the production OpenID Connect provider and register the confidential client. Confirm verified email claims and whether users with reassigned addresses should inherit earlier saved choices for that address.
- Confirm production hosting, SQLite backup location, cache capacity, request limits and query-log retention. The current storage layout supports a single application host.
- Decide whether to add a separate identifier format for users who wish to edit their portrait without exposing a digest derived from their email address.
