<?php

return [
    'key' => 'There is one. It isn’t in this file, so that nobody can use it who finds the file.',
    'state' => ['waiting' => 'Not proven yet', 'proven' => 'Proven', 'gone' => 'The service doesn’t know it anymore'],
    'erase_goes' => 'Your code page, and everything read from the accounts you connected, with their keys',
    'privacy' => [
        'title' => 'Code pages',
        'list' => [
            'Members can connect an account at a service such as GitHub to show their projects. We then read what everybody can see there: the account’s name, its public projects with their languages and versions, and how many changes were made on each day of the last year.',
            'We don’t keep email addresses, the words of changes, or pictures from there.',
            'Where a service allows it, members can add a key that can only read what they did. Then private work counts, too: only how many changes on which day, never the names, addresses or contents of private projects. The key is kept encrypted, goes only to that service, and is deleted when it’s disconnected.',
            'Our server asks. Your own browser never contacts these services when you look at a code page.',
            'Members decide what shows and who sees it. This community can show the same projects on other pages, too, always to the same people only. Disconnecting deletes everything right away. When a service stops knowing an account, what we’ve read is deleted after 30 days.',
        ],
    ],
];
