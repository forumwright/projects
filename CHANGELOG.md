# What changed

## 0.1.2

- Members can give a server they connected a name of their own, in their settings under Code. It shows instead of the address; the link still leads there, and the address shows when somebody points at the name. Names that look like another service or like somebody else's address are turned away, and GitHub, GitLab.com, Codeberg and Gitea.com keep their own
- A long address on the code page breaks behind a dot, never inside a word
- The year fits its card and doesn't scroll sideways anymore. Where there's little room, it shows the newest six months
- "Newest versions" shows one row for each project, its newest

## 0.1.1

- The year from a Forgejo, a Gitea or Codeberg counts changes now, as the one from GitHub does: what was pushed to main branches. Before, each tag, new branch and answer counted as well, and a day on which many projects were moved there looked like thousands of changes
- A project that's pushed for the first time counts as one, however much it brings along. Copies, mirrors and changes that are pushed by force once more don't count
- Accounts that are connected already are read again by themselves. Until that's done, the page says that it's still reading
- A project whose part hasn't been looked at yet says "Still being read" instead of nothing

## 0.1.0

The first version.

- A code page for each member who connects an account, and a card on their profile
- A year of work, newest versions, projects with "Made it" or "Helps", and languages
- GitHub, Codeberg, and the Forgejo and Gitea servers the owner names
- Accounts are proven with a short address on the member's profile there, without a password or a key
- With a key that can only read what they did, private work at Forgejo and Gitea counts, too: how much, never what or where. Keys that can do more are turned away
- One private project can count for a public one, as a number
- Members pick, sort and name what shows, and say who sees it
- A page for the owner: whether everything works, which services there are, and taking a code page off a profile
