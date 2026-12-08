-- 016: upozornění do Android appky Rodina přes Firebase Cloud Messaging.
-- push_subscriptions teď drží dva druhy odběru: 'web' (Web Push, endpoint + klíče) a 'fcm' (endpoint = token zařízení).

ALTER TABLE push_subscriptions
    ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'web' AFTER user_id,
    MODIFY p256dh VARCHAR(120) NULL,
    MODIFY auth   VARCHAR(40)  NULL;
