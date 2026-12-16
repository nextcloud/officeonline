<!--
  - SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
  - SPDX-FileCopyrightText: 2013-2016 ownCloud, Inc.
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Office Online integration

> [!WARNING]
> Microsoft retires Office Online Server on December 31, 2026. After that date it gets no security updates, bug fixes or support ([announcement](https://techcommunity.microsoft.com/blog/officeeos/announcing-the-retirement-for-office-online-server/4462402)). Microsoft recommends Microsoft 365 and names no on-premises successor.
>
> We will fade out support for this app. For document editing in Nextcloud, please move to one of the supported options:
> - [Nextcloud Office](https://apps.nextcloud.com/apps/eurooffice), based on Euro-Office
> - [Collabora Online](https://apps.nextcloud.com/apps/richdocuments)
>
> Professional support for both is available through [Nextcloud Enterprise](https://nextcloud.com/enterprise/).

[![REUSE status](https://api.reuse.software/badge/github.com/nextcloud/officeonline)](https://api.reuse.software/info/github.com/nextcloud/officeonline)

![](./screenshot.png)

## Branches

We currently maintain two branches for compatibility with Nextcloud versions:

- main (Nextcloud 24 upwards)
- stable1 (Nextcloud 22-23)

## Audit log

With the _Auditing / Logging_ app enabled, these actions are written to the audit log:

| Operation | Logged when |
|---|---|
| `officeonline.admin_settings.updated` | An admin setting's value changes; the names of the changed settings, the server URL and whether certificate verification is disabled are logged |

## Development setup

Just clone this repo into your apps directory ([Nextcloud server](https://github.com/nextcloud/server#running-master-checkouts) installation needed). Additionally, [npm](https://www.npmjs.com/) and [Node.js](https://nodejs.org/en/download/package-manager/) are needed for installing JavaScript dependencies and building the frontend code.

Once npm and Node.js are installed, this can be done by running:
```bash
npm ci
npm run dev
```

### WOPI validator

`tests/validator/run.sh` runs Microsoft's
[WOPI validator](https://github.com/microsoft/wopi-validator-core) against the WOPI
endpoints of a running Nextcloud with this app enabled and `wopi_allowlist` unset.
It needs Docker. Set `OFFICEONLINE_TEST_BASE_URL` to the URL the server answers on and
`NEXTCLOUD_ROOT` to the server checkout, or `OFFICEONLINE_IT_CONTAINER` to run against
the Nextcloud in a container. CI fails when a test fails that isn't in
`tests/validator/known-failures.txt`, or when a listed test no longer fails. Extra
arguments go to the validator, e.g.
`tests/validator/run.sh -n CheckFileWithInvalidAccessToken` runs one test without comparing.
The setup is a frozen copy of the one in [nextcloud/office](https://github.com/nextcloud/office/pull/259),
where the maintained version lives.

## Installation

### Server

You will need an working on-premise Office Online server which has added the Nextcloud server as a trusted host for WOPI. The cloud-based Office 365 is not supported.

- [Deploy Office Online Server](https://docs.microsoft.com/en-us/officeonlineserver/deploy-office-online-server)

## Support

- [Our Forum](https://help.nextcloud.com/c/apps/officeonline/173)

Enterprise users who need a more reliable and scalable solution can take advantage of Nextcloud GmbH's optional support contract for Office Online integration. Find out more about Enterprise support over here: https://nextcloud.com/enterprise/

- [Request a quote](https://nextcloud.com/enterprise/buy/)


## Known problems

- Users are not removed or document is not unlocked with Chrome (or chromium-based browsers)
  - This is a known problem according to different sources for the Office Online Server and is out of scope of the Nextcloud intergration. You can work around this by configuring a lock timeout for the files_lock app or manually unlocking file file
  - https://stackoverflow.com/questions/62062629/office-online-server-didnt-send-unlock-action-when-i-closed-the-session
  - https://social.msdn.microsoft.com/Forums/office/en-US/1b783d1c-c686-4b2d-b23f-4977e6bed806/wopi-unlock-call-never-gets-triggered-in-chrome-and-latest-edge-browser?forum=os_office
