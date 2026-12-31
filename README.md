<h1 align="center"><img src="https://raw.githubusercontent.com/forumwright/projects/main/.github/pictures/projects.svg" alt="" width="112" height="112"><br>Projects for Forumwright</h1>

<p align="center"><strong>What your members build, on their profile.</strong><br>A year of work, their projects, languages and newest versions, straight from GitHub, Forgejo, Gitea and Codeberg.</p>

<p align="center"><a href="https://forumwright.com">Forumwright</a> · <a href="https://community.forumwright.com">Our community</a> · <a href="CHANGELOG.md">What changed</a> · <a href="https://community.forumwright.com/t/extensions">Help</a></p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/forumwright/projects/main/.github/pictures/code-dark.webp"><img src="https://raw.githubusercontent.com/forumwright/projects/main/.github/pictures/code.webp" alt="A member's code page: their name on a dark band with the changes of a year, a square for each day, the newest versions, their projects and the languages they write" width="860"></picture></p>

## What you get

- **A code page for each member** who wants one, and a card with the same on their profile.
- **A year of work.** One square for each day, darker where more was done, and a table by month for everybody who'd rather read numbers.
- **Projects with a part.** "Made it" or "Helps" is worked out from the project itself. Nobody types it in.
- **Newest versions** of what they've made, and the languages they write.
- **Proven accounts.** At GitHub, at Codeberg, and at the Forgejo and Gitea servers you name.
- **Private work as a number.** Members can add a key that only reads what they did. Then private work counts, too: how much, never what or where. One private project can count for a public one.
- **A block for your homepage.** What was worked on last, what some members show, or projects you pick: as cards or one below the other, with whose they are. A page with everybody's projects is behind it.
- **Members decide.** Which projects show, in which order, under which title, and who sees them: everyone, members, their connections, or nobody yet. That counts for the block and the page with everybody's projects, too: each visitor gets a list of their own.
- **On the phone, in the dark, from right to left**, and with a keyboard or a screen reader.

## Connected in two minutes

A member types their name there, puts one short address on their profile, and presses "Look now". That needs no password and no key. The address leads people to their profile in your community, so it can stay.

For Forgejo, Gitea and Codeberg there's a second way: a key with a single right, "user: read". We try it before it's kept, and turn away one that could change something or open code. It's kept encrypted, goes only to its own server, and nobody sees it again.

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/forumwright/projects/main/.github/pictures/connect-dark.webp"><img src="https://raw.githubusercontent.com/forumwright/projects/main/.github/pictures/connect.webp" alt="Connecting an account in three steps: where your code is, showing that it's yours with a short address, and picking what shows" width="860"></picture></p>

## On the phone

<p align="center"><img src="https://raw.githubusercontent.com/forumwright/projects/main/.github/pictures/phones.webp" alt="Three phones: the card on a profile, the code page in the dark, and a member sorting their projects" width="860"></p>

## Easy on your server, and on GitHub

- **Nothing is asked while a page is drawn.** A small task in the background looks at each account once a day.
- **It leaves room.** Without a key GitHub answers 60 questions an hour for your whole server, and your own updates come from there, too. Projects stops while 25 are left.
- **When a server is away, nothing is lost.** What's there stays, and Projects goes on by itself.
- **Your visitors' browsers never contact these services.** There are no pictures and no scripts from there.

## Install

Projects needs Forumwright 0.1.1-beta or newer. In your site, open **Admin → Extensions → Browse**, look for **Projects** and install it. Or on the command line, in Forumwright's folder:

```bash
composer require forumwright/projects
```

Then turn it on under **Admin → Extensions**. Members find it in their settings, under **Code**. Your own page is **Admin → Extensions → Projects**: whether everything works, who has connected an account, and which services there are. To add your own Forgejo or Gitea, type its address there.

The block is in the page builder, under "Live from your community": **Admin → Pages**, open your home page, add **Projects**. The page with all of them is at `/code`.

## What it keeps

The account's name, its public projects, and one number for each day of the last year. No email addresses and no words of commits. Of a private project that a member lets count, only its number at the service, its first day and how many changes it had, never its name. Members can download it. Disconnecting deletes it right away, and so does erasing an account.

## Good to know

- The first year of a very busy member takes a while: about a minute for every 400 changes. The page fills up by itself.
- When somebody connects two services, each day takes the busier one, never both together. Work that's in two places counts once.
- At Forgejo, Gitea and Codeberg, private work included, a change counts on the day it's pushed to the main branch. Tags, other branches, issues, copies and mirrors don't count. A project that's pushed there for the first time counts as one, however much it brings along: that wasn't this day's work. So the number can be a little too low, but not too high. Two things it can't see: somebody else's project that a member keeps pushing to an ordinary one of theirs, and changes of an earlier day that are pushed again by force.
- At Forgejo and Gitea, whoever has a key with "user: read" could also add a runner in that member's name, and a runner gets the code of the projects it works for. There's no smaller right. On a server of your own you can close that. In nginx:

  ```nginx
  location ~ ^/api/v1/user/actions/runners/registration-token { return 403; }
  ```

  Take it as it is: with `location =` a slash at the end gets around it.
- Members can give a server they connected a name of their own. "Proven" stands beside it, so names that look like another service or somebody else's address are turned away. Your team sees the address and the name in the admin.
- GitHub's search only knows the main branch of public projects. Work elsewhere doesn't count.
- Somebody who uploads another person's code as their own gets "Made it" here, as they do there. Your team can take a code page off a profile.

## License

MIT, see [LICENSE.md](LICENSE.md). Made by [Forumwright](https://forumwright.com).
