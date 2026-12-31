# What changed

## 0.1.4

- The page with everybody's projects, and the block with what was worked on last, left out what somebody had made in an organization. Now each project that says "Made it" on its member's code page can stand there, too. Who sees which one stays as each member has said, and what they hide stays hidden
- On a phone, the tabs on a code page go on in a second row. Before, the last ones were cut off, and people had to push them sideways

## 0.1.3

- A block for the page builder: what was worked on last, what some members show, or projects you pick. As cards or one below the other, with whose each project is
- A page with everybody's projects, at `/code`. It's in the site's sitemap as soon as there's a project that everybody may see
- Both follow what each member has said about who sees their projects. The list is made for each visitor and never kept for the next one: somebody who's blocked, or isn't a connection, doesn't see what they wouldn't see on the code page
- A project without a title of its own gets one from its folder: "social-groups" is "Social Groups". A title the member has given stays as it is
- Descriptions come without their links and what only leads to them, such as "Docs: https://…". The project itself is the link
- In a community that's closed to visitors, or not open yet, code pages lost their look and their buttons, for members as well. They're back
- Code pages begin where the site's logo does, as all other pages do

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
