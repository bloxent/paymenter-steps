# Steps for Paymenter

For everything you sell that a person has to do: a website, a server set up by hand, a machine that has to be built in. The customer pays, the work begins, and they follow it like a parcel. You see whose turn it is, what is late, and how long it really takes. By Bloxent, part of Zrzur.

<!-- cover -->
![Steps for Paymenter: work by hand, followed like a parcel](art/cover.png)
<!-- /cover -->

**For your customers**

- **They see where it stands.** All steps with their days on one page, on top of the dashboard and on the page of the service.
- **When it will be ready.** Counted from how long it took before, not guessed. It appears as soon as three were finished, and gets better with every one.
- **They give what you need.** Lines, longer text, choices, files, passwords. If something is missing, the step comes back with your words, and what they wrote before is still there.
- **They say yes, or ask for a change.** You decide how often. Then everybody knows when it is finished.
- **The days you worked are given back.** If you want, the paid time gets longer by them. Days you waited for the customer are not counted.
- An email and the bell of the shop when it is their turn, when a step begins and when it is ready, in their language. Steps nobody has to hear about stay quiet.

**For your team**

- **One list.** Whose turn it is, what is late, who does it. What the customer gave stands beside the step it is for.
- **One button.** *Step is done* takes your text and files along and begins the next step.
- **Back to a step,** with a sentence on what is missing. Let it rest while you wait for a part. Give it to somebody else.
- **Notes** only your team reads, and a word for the team in every step.
- **Know what takes long.** For every way the usual time and the longest step. Time you wait for a customer or let it rest is not mixed with yours.

**For you**

- **Five ready ways** in seven languages: a server set up by hand, a website or a design, a machine of its own, moving a server to you, and one with only three steps. Change every word, move steps with the mouse, copy a whole way.
- The work begins by itself when a product is paid, or by hand for any service.
- The page of the product shows how it goes on after the payment, and how long it usually takes.
- **Passwords do not stay.** What customers give is kept encrypted. Something secret never stands in an email, and is deleted as soon as the work is over.

<!-- pictures -->
## In pictures

### They see where it stands

Every step with its day, whose turn it is, and when it will probably be ready. One press says yes, or asks for a change.

![The page of the customer with a draft to look at and all steps beside it](art/look.webp)

### One list for your team

Whose turn it is, what is late, and what the customer gave, beside the step it is for. One button ends the step and begins the next.

![The page of the team with the list of work, the steps and what the customer wrote](art/board.webp)

### Ask for what you need

Lines, longer text, choices, files, or something secret that is deleted when the work is over.

![The page of the customer with a field for a key](art/key.webp)

### On top of their dashboard

Everything that goes on, and a button only where it is their turn.

![The dashboard with three pieces of work and their progress](art/dashboard.webp)

### Before somebody buys

The product shows how it goes on after the payment, and how long it usually takes.

![The page of a product with its steps and the usual time](art/product.webp)

### Know what takes long

For every way the usual time and the step that takes longest, counted from the work you finished.

![The list of ways with the usual time and the longest step](art/ways.webp)

### Built with the mouse

Five ready ways to begin with, in seven languages. Move steps, change words, say who does what.

![The editor of a way with a step opened](art/edit.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install steps` on the command line. By hand:
<!-- /way -->

1. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentSteps`.
2. Turn on **Steps**.
3. Under *Steps, Ways* make a way, begin with a ready one, and choose the products it is for.
4. Helpers need the rights *See the work and what customers gave for it* and *Do the work* in their role.

Tried with Paymenter 1.6.3.

## Good to know

- A changed way holds for new work. What goes on already keeps its steps.
- Only new payments begin work by themselves. For services that were there before, use *Begin work by hand*.
- Giving back days moves the day the service ends. A bill for the next time that was already written keeps its date.
- The probable day is a sign, not a promise. Without three finished ones there is none, and you can turn it off for each way.
- Files may be pictures, PDF, text, tables, archives, sound, film and fonts, up to 12 MB each, or less if your PHP allows less. Only the customer and your team can open them.
- The clock of Paymenter has to run, as it does for renewals. Every hour it reminds a customer once when their time is over, and tells you what is late.
- When a service is cancelled, its work stops. When it is paused for a bill, the work stays as it is.
- With [Guard](https://github.com/bloxent/paymenter-guard) the work is part of what a customer can download about themselves, and is deleted with the account.
- Not tried: a real mail server, and hundreds of pieces of work at once.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
