-- Only custom styles are stored in SQLite. Bundled styles come from the release.
CREATE TABLE IF NOT EXISTS accounts (
    id INTEGER PRIMARY KEY,
    email TEXT NOT NULL UNIQUE,
    email_hash TEXT NOT NULL UNIQUE,
    authentik_hash TEXT NOT NULL UNIQUE,
    verified INTEGER NOT NULL DEFAULT 0,
    password TEXT,
    provider_id TEXT UNIQUE,
    admin INTEGER NOT NULL DEFAULT 0,
    revision INTEGER NOT NULL DEFAULT 1,
    language TEXT NOT NULL DEFAULT '',
    seed TEXT NOT NULL DEFAULT '',
    alias TEXT UNIQUE,
    style TEXT,
    choices TEXT NOT NULL DEFAULT '{}',
    picture_format TEXT,
    picture BLOB
);
CREATE UNIQUE INDEX IF NOT EXISTS only_admin ON accounts(admin) WHERE admin = 1;

CREATE TABLE IF NOT EXISTS confirmations (
    digest TEXT PRIMARY KEY NOT NULL,
    email TEXT NOT NULL,
    purpose TEXT NOT NULL,
    account_id INTEGER REFERENCES accounts(id) ON DELETE CASCADE,
    revision INTEGER,
    password TEXT,
    provider_id TEXT,
    language TEXT NOT NULL,
    expires INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS pending_expiry ON confirmations(expires);

CREATE TABLE IF NOT EXISTS limits (
    bucket TEXT PRIMARY KEY NOT NULL,
    attempts INTEGER NOT NULL,
    expires INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS styles (
    name TEXT PRIMARY KEY NOT NULL CHECK(name <> 'comet'),
    hybrid INTEGER NOT NULL DEFAULT 0,
    assets TEXT NOT NULL
);

-- Bundled styles live outside the styles table. Keep custom style references in sync.
CREATE TRIGGER IF NOT EXISTS rename_style AFTER UPDATE OF name ON styles
WHEN OLD.name <> NEW.name
BEGIN
    UPDATE accounts SET style = NEW.name WHERE style = OLD.name;
END;

CREATE TRIGGER IF NOT EXISTS remove_style AFTER DELETE ON styles
BEGIN
    UPDATE accounts SET style = NULL, choices = '{}' WHERE style = OLD.name;
END;
