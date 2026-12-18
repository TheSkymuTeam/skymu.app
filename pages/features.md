# Skymu Features

Skymu is a multiplatform recreation of classic Skype, bringing the nostalgic Skype user interface into the modern era with support for multiple different messaging services. Here is an overview of what Skymu can do.  
**Last revision:** December 8, 2026

## Messaging

- Send and receive messages across supported plugins
- Message sending animation while a message is being sent
- Deleted messages properly delete in real time
- **Edit your sent messages**
- Markdown rendering via Markdig, including proper formatting support
- Shortcode emoji support (e.g. `:smile:`)
- Phishing link detection: masked Markdown links that redirect to a different destination than displayed will show a warning
- Image attachments cached locally, with magic-byte extension sniffing for correct file types
- **Multiple image attachments per message**
- **Inline GIFs**
- **Discord stickers, including animated/APNG stickers**
- **Receiving files**
- **Clipboard attachment paste**
- **Upload progress UI**
- **Persistent URL-only attachments**
- **Persistent downloaded-file state and local file paths**
- **Cross-platform file extension icons**
- Reply/quote support via parent message references
- `/me` action message support
- File sending support with localized send file prompt
- **Message context menu**, including copy, reply, edit/delete for eligible messages, bookmark, and profile actions
- **@mention menu** with member matching, disambiguation, keyboard navigation, completion, and recipient insertion
- **Recents last-message previews**
- **Live sidebar search filtering**
- **Per-conversation unread counts**, synced from supported plugins and preserved locally
- **Server-nickname display**, opt-in where supported
- **Server role colors**
- **Skype 4/5/6 unread badges and tab unread indicators**
- **Skype 4/5/6 message context-menu reliability**

## Servers

- Full server support, including channels organized under a server
- Collapsible channels
- Channel type icons with finalized icon colors: light blue for text channels, dark blue for announcements and forums, dark green handset for voice channels
- **Channel descriptions**
- **Server roles and role colors**
- **Discord guild-folder ordering** for server lists
- **Discord server-channel browsing**
- Server unread counts are available where supported; **Discord server-unread reporting is currently disabled**
- **Discord DM and group-chat unread counts remain supported**

## Calls

- Voice and video call support via the ICall plugin interface
- Incoming call notifications with accept/decline
- Mute and video toggle during calls, signalled to the remote party where the platform supports it
- **Call audio mute state synchronized to remote callers**
- Call started and call ended notices shown in conversation history, with duration
- **More accurate call notices and call-history behavior**
- Call sounds
- **Call reconnecting sound**, opt-in as an alternative to the normal call-out sound
- Opt-in accuracy setting: unreleased 'room-style' call UI from the mid-2012 Skype 5.5 mockups

## Status

- Set your Skype status from within the app by clicking the status icon
- Context menu to set Skype status

## Login and Credentials

- **Discord login without requiring users to paste a token**, including QR-code login and supported CAPTCHA flows
- **Discord contact lookup**
- **Discord friend requests**
- **Discord CAPTCHA handling**, including browser fallback
- Credential storage using the Windows Credential Manager, with cross-platform support, the modern secure approach since Windows Vista
- Optional credential storage to file (`credentials.xml`) as an alternative
- Optional automatic login when credentials are saved
- **Multiple saved sessions per plugin**
- **Switchable user accounts**
- Built with multiple saved sessions per plugin and switchable user accounts in mind

## Notifications

- Notifications support, made accurate to classic Skype behavior
- **Native desktop notifications**
- **Platform-specific notification defaults**
- Opt-in setting to force active notifications to use blue instead of the accurate orange
- **Unread and ping notification accuracy improvements**
- Notifications are cleared on sign-out

## Accuracy and Appearance

- Skype 4, 5, 6, and 7 era UI themes, selectable from settings
- Light and dark theme support: a dark color mode applies a pixel shader effect to all themed UI assets, with full support across all four Skype eras
- **Colorway system**: themes are loaded from `Colorways/*.axaml` at startup with live switching and automatic fallback to `default`
- **Colorways include default, Discord, new Discord, pink, purple, red, and UWP dark**
- **Per-colorway `Highlighter` and unread-badge gradients**
- **Orange unread badges and unread-count indicators**
- **Skype 4/5/6 unread tab states**, including Skype 5 `-unread` and `-unread-empty` tab images
- **Skype 7 unread badges**
- **Message editing and reply highlighting**
- **User list** and **native user-list window**
- **Profile window** and **profile card**
- **Skype splitter grippers**
- Complete window border support
- Skype Sounds
- **Native Skype theming**
- **Skype Home restored**, with SH.API COM bridge integration, native recreation, per-colorway theming, community ads, and `mappings.json`
- Opt-in setting to disable community ads while using Skype Home
- Dynamic sidebar tabs: opt-in accuracy matching Skype 5.5.x through 5.10.x behavior, where selected tabs take up most sidebar width and unselected tabs are fixed at 32px. Disabled by default.
- Buttons automatically size to text, which also helps with alternative language support
- Menu Bar items accurately sized
- **Native menu bar on supported platforms**
- Opt-in setting to use the 'Classic Windows' Skype main color instead of dynamic colors
- Remember window positioning: window size, location, sidebar size, and related layout across sessions
- Conversation list selection triggers on mouse button release for accurate Skype behavior
- **Tab clicks can keep the currently open conversation**
- **Server order restored from Discord guild folders**

## Database

- Full Skype-compatible SQLite database (`main.db`) stored per-account and per-plugin under AppData
- Schema covers Accounts, Contacts, Conversations, Participants, Messages, and Transfers tables, with over 90% column compatibility with original Skype databases for use with legacy Skype tooling
- Versioned database with automatic wipe-and-recreate on schema change, with a user-facing prompt when a newer database version is encountered
- Upsert-based writes for contacts, conversations, participants, and messages, safe to call repeatedly without duplicates
- **Unread counts persisted**
- **Multiple attachments persisted**, including attachment type, URL-only and downloaded attachments
- Image attachments stored and tracked in Transfers, recoverable across sessions
- **SkymuDB image cache support**
- Call history stored as typed message rows (call started/ended) compatible with Skype database readers
- **MessageLogger**: opt-in setting to retain original versions of edited and deleted messages

## Networking (Bifrost)

> **Note:** Bifrost is no longer used.

- Custom TLS layer built on BouncyCastle, bypassing Windows SChannel for compatibility with Vista and Windows 7
- Three certificate store modes: Embedded (built-in `cacert.pem` bundle), System (Windows certificate store), Custom (user-supplied PEM file), configurable via `ratatoskr.xml`
- Full certificate chain walking with signature verification, expiry checks, and depth limiting
- SAN (Subject Alternative Name) hostname verification with wildcard support; optional CN fallback for older certificates
- SNI (Server Name Indication) always sent
- Dual-stack IPv4/IPv6 socket support

## Plugins

Skymu is built on a plugin system using **Yggdrasil** interfaces. Plugins are written against one or more of the following interfaces:

- **ICore**: required for all plugins; authentication, messaging, contacts, conversations, presence
- **ICall**: plugins that support voice and video calling
- **ICaptcha**: plugins that support CAPTCHA solving
- **IUnread**: plugins that sync authoritative unread state and mark conversations read
- **IListManagement**: contact search and add flows
- **IExtras**: plugin-specific menu actions exposed through the Extras menu

Supported plugins include:

- **Discord**: QR-code and CAPTCHA-supported login, real-time messaging via WebSocket gateway, presence/status updates, voice calls, server/channel browsing, server roles, nicknames, mentions, contact/friend flows, multi-attachment, sticker, GIF, download, and read-state support. Discord server-unread reporting is currently disabled; DM and group unreads remain active.
- **Matrix**: decentralized, open messaging protocol. Supports Beeper passwordless email OTP authentication and E2EE SAS verification.
- **Tox**: peer-to-peer, serverless encrypted messaging protocol with no central infrastructure.
- **MSNP11**: Microsoft's classic MSN Messenger protocol, bringing back the original Windows Live Messenger experience.
- **Chat Completions**: chat-completion plugin support.

## Localization

- Multiple language support
- Opt-in setting to follow system regional variances: time format, date format, units
- Localized updater and send-file dialogs
- Localized message, profile, conversation, call, status, and mention UI
- Supported language packs, including French, Danish, Urdu, pirate English, Gen Z English, Skymu variants, and others

## Other

- **Auto updater**, with GitHub releases, release packaging, `Package`, versioning, beta/build-tag handling
- **Autorun support**
- **Image viewing**
- **Group chat support**
- **Settings panel**, including opt-in accuracy settings
- **XML-based configuration system** (`shared.xml`) with versioning and automatic reset on corruption or format mismatch
- **Yggdrasil cross-platform config** (`ratatoskr.xml`) for networking settings
- **Multiple application instances**, opt-in
- **Start with the window minimized**, opt-in
- **Report a bug / Give feedback**
- **Discord QR/CAPTCHA flows**
- **Per-user statistics privacy**: opt-in anonymization of username and display name
- **Skymu Web Services controls**: opt-in communication, or fully block communication with Skymu server/updater, opt-in
- **Funky Mode**
- **Easter egg**: opt-in setting to replace all dialog icons with 'Niko' from *Oneshot*

## Website and Wiki

- Download and community links available at [skymu.app](https://skymu.app)
- Documentation and wiki available at [skymu.app/wiki](https://skymu.app/wiki)
