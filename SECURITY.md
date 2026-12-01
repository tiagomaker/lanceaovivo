# Security policy

## Supported versions

Only the latest commit on `main` receives security fixes.

## Reporting a vulnerability

Please don't report security problems in public issues.

Use GitHub's private reporting instead: open the [Security tab](https://github.com/tiagomaker/lanceaovivo/security) of this repository and choose **Report a vulnerability**. Include:

- what the problem is and where it is;
- steps to reproduce it, or a proof of concept;
- the impact you expect.

You'll get an acknowledgement within a few days. Once a fix is ready, the advisory will be published with credit to you, unless you'd rather stay anonymous.

## Deployment notes

The Docker defaults are for local use only. Before exposing an instance:

- change `REVERB_APP_KEY` and `REVERB_APP_SECRET`;
- change the master account's e-mail and password;
- serve the app and the WebSocket port over HTTPS.
