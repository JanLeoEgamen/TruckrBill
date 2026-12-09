<?php

// The page guides, keyed by route name. A page that has one gets a "?" button in the top right
// corner (ui/account-bar); it opens the guide drawn by <x-module-guide />. The words go through
// __() when drawn; keep the control names the same as the ones on the page.
//
// Write each step as a person would say it out loud: what to do, then why or what happens next.
// Short sentences, no jargon, the page's own button names in the text.
//
// A step: [title, what to do, control, scene, permission needed to see it (optional or null),
// condition (optional)]. A condition ties the step to what is switched on, so the guide never
// explains something the page does not have; "!" means "only while it is off". The names are
// the ones in <x-module-guide />.
// A scene is a small mock of that part of the screen, with sample data:
//   [type, heading, badge, rows, what happens after the control is pressed (or null)]
//   card  rows "left|right"; the control sits under them
//   form  rows "Label|value", filled in one by one; the control submits
//   list  heading = what is typed in the search box, rows "name|status"; badge says where the
//         control is: 'top' (beside the search) or 'row' (on the first row)
//   tabs  heading = the other tabs "A|B", rows = what the chosen tab shows ("left|right")

return [

    'dashboard' => [
        'title' => 'Dashboard',
        'steps' => [
            ['Your day at a glance', 'This is the first page you see. It shows only the cards your account may follow, so what you see depends on your role.', 'Dashboard', ['card', 'Welcome', null, ['Pages you can open|4'], null]],
            ['Jump to any page', 'The shortcuts list every page you can use. Press one to go there without opening the side menu.', 'Users', ['list', 'Jump to…', 'row', ['Users|', 'Roles|'], null]],
        ],
    ],

    'roles.index' => [
        'title' => 'Roles',
        'steps' => [
            ['Create a role', 'Name it after the job, for example Support. A role is a bundle of permissions you can give to many people.', 'Add Role', ['form', 'Create Role', null, ['Role Name|Support'], null], 'create roles'],
            ['Tick its permissions', 'Choose exactly what its people may do, and nothing more. You can only give access that you have yourself.', 'Create Role', ['card', 'Permissions', null, ['view users|✓', 'edit users|✓', 'view audit-logs|✓'], 'Role created'], 'create roles'],
            ['Review a role', 'See what a role allows and how many users hold it. Protected roles are locked and cannot be changed.', 'View', ['list', 'All roles', 'row', ['Support|2 users', 'Customer|140 users'], null]],
        ],
    ],

    'users.index' => [
        'title' => 'Users',
        'steps' => [
            ['Add a user', 'Enter their name, email and a password.', 'Add User', ['form', 'Create User', null, ['First Name|Maria', 'Email|maria@example.com', 'Password|••••••••••'], null], 'create users'],
            ['Give them a role', 'Pick at least one role. A user without a role cannot open any page that needs a permission.', 'Create User', ['card', 'Select roles', null, ['Customer|✓', 'Support|'], 'User created'], 'create users'],
            ['Invite by email', 'Enter an address and pick a role, add another row for each person, then send. Each gets a one-time link to sign up with that role. Unused invites are listed below, to resend or cancel.', 'Invite', ['form', 'Invite People', null, ['Email address|maria@example.com', 'Role|Customer'], 'Invite sent'], 'create users'],
            ['Find someone', 'Search by name or email, or filter by role to see who holds it.','All roles', ['list', 'maria', 'top', ['Maria Santos|Customer', 'Mario Cruz|Support'], null]],
            ['Change an account', 'Edit details, reset a password or change roles. You cannot change your own roles, so nobody can promote themselves.', 'Edit', ['list', 'maria', 'row', ['Maria Santos|Customer'], null], 'edit users'],
        ],
    ],

    'settings.index' => [
        'title' => 'System Configuration',
        'steps' => [
            ['Make it yours', 'Branding sets the app name, the logo and the colour theme. The change shows on every page after you save.', 'Branding', ['tabs', 'Notifications|Public pages', null, ['App name|Acme', 'Theme|Ink'], null]],
            ['Set notices', 'Notifications says how updates are delivered and who else gets a copy. Public pages holds the help, privacy and terms texts.', 'Notifications', ['tabs', 'Branding|Public pages', null, ['Email|On', 'Google Chat|Off'], null]],
            ['Undo a mistake', 'A setting you changed is marked Edited and shows its old value. Press Undo to put just that one back before you save.', 'Undo', ['card', 'App name', 'Edited', ['Was|Acme', 'Now|Acme Freight'], 'Restored'], 'edit settings'],
            ['Save', 'One button saves the changes of every tab together. If something is wrong, the page opens the tab with the problem and tells you what to fix.', 'Save Configuration', ['card', 'Unsaved changes', '2', ['Theme|Edited', 'Email|Edited'], 'Saved'], 'edit settings'],
        ],
    ],

    'audit-logs.index' => [
        'title' => 'Audit Trail',
        'steps' => [
            ['Search the history', 'Filter by person, action, record, type, result or dates to find out who did what and when. Entries cannot be edited or deleted.', 'Search', ['list', 'maria', 'top', ['Maria signed in|OK', 'Mario changed a role|OK'], null]],
            ['Open an entry', 'See who did it, from which address and browser, and what changed before and after. A Failed result shows something that was refused.', 'Details', ['list', 'maria', 'row', ['Role updated|OK', 'Sign in|Failed'], null]],
            ['Export it', 'Download the filtered list as a CSV file to keep, share or check in Excel.', 'Export CSV', ['card', 'Filtered list', null, ['Entries|128'], 'audit-trail.csv saved']],
        ],
    ],

    'audit-logs.show' => [
        'title' => 'Audit entry',
        'steps' => [
            ['Read the entry', 'This is who did it, when, with which result and from which browser.', 'Details', ['card', 'Role updated', 'OK', ['Person|Mario Cruz', 'When|Dec 1, 10:12'], null]],
            ['Compare the values', 'What changed lists each field with its value before and after. Passwords are never stored in the trail.', 'What changed', ['card', 'Name', null, ['Before|Support', 'After|Support team'], null]],
            ['Go back', 'Return to the whole list with your filters still in place.', 'Back to the list', ['card', 'Audit entry', null, ['Result|OK'], null]],
        ],
    ],

    'notifications.index' => [
        'title' => 'Notifications',
        'steps' => [
            ['Read your updates', 'Everything that concerns you lands here, newest first. Unread ones are marked so you can spot them. Press one to open what it is about.', 'Open', ['list', 'Latest', 'row', ['Your access was updated|Unread', 'Welcome|'], null]],
            ['Use the bell', 'The bell in the top corner shows how many are unread and the latest few, on every page, so you do not have to come back here.', 'Notifications', ['card', '🔔 Latest', '2', ['Your access was updated|now', 'Welcome|5m'], null]],
            ['Also by email', 'The same updates are sent to your account email address, so you still hear about them when you are not on the site.', 'Notifications', ['card', 'New email', null, ['Your access was updated|now'], null], null, 'email'],
            ['Also in Google Chat', 'Updates can reach you as Google Chat messages once your account is synced. See the Google Chat card on your Profile to set it up.', 'Open', ['card', 'Google Chat', null, ['Your access was updated|now'], null], null, 'chat'],
            ['Clear the badge', 'Mark everything as read in one go, and the number on the bell goes away.', 'Mark all as read', ['card', 'Notifications', '2', ['Unread|2'], 'All caught up']],
        ],
    ],

    'profile.edit' => [
        'title' => 'Profile',
        'steps' => [
            ['Keep your details right', 'Update your name and email. Staff and the notifications use these, so keep them current.', 'Save', ['form', 'Profile Information', null, ['First Name|Maria', 'Last Name|Santos'], 'Saved']],
            ['Change your password', 'Type your current password, then the new one twice. Use a long one you do not use anywhere else.', 'Save', ['form', 'Update Password', null, ['Current Password|••••••••', 'New Password|••••••••••'], 'Saved']],
            ['Get updates in Google Chat', 'The Google Chat card shows whether you are synced. If not, install the app from the card, and it sends you a welcome message once it works.', 'Install', ['card', 'Google Chat', 'Not synced yet', ['Messages|Off'], 'Synced'], null, 'chat.card'],
            ['Leave only if you mean it', 'Delete Account removes your account for good, and asks you to confirm with your password first.', 'Delete Account', ['card', 'Delete Account', null, ['Confirmation|required'], null]],
        ],
    ],

];
