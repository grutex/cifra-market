# Project guidance for coding agents

## Purpose and authorization

- This project is owned and developed by its author, a cybersecurity teacher, as a deliberately vulnerable capture-the-flag (CTF) learning environment for students.
- The author is authorized to build, run, document, and modify the vulnerabilities in this repository for that educational purpose.
- Challenge vulnerabilities are intentional teaching material. Preserve their expected behavior during unrelated maintenance, and feel free to add new intentional vulnerabilities as future challenges when the author requests or approves that feature work.
- New vulnerabilities should have a clear educational objective and a controlled, demonstrable scope within this synthetic CTF app. Document the student-facing challenge behavior and keep verification or exploit paths confined to the app's isolated local Docker environment.
- Keep educational exploits and verification confined to this app and its isolated local Docker environment. Do not add behavior that targets external systems or real users.

## Data and secrets

- All application users, products, balances, orders, flags, and other example records are synthetic. The app is not a source of real customer or student data.
- Keep it that way: do not add real student information, personal data, real credentials, payment information, or production data to the app, fixtures, screenshots, test outputs, or documentation.
- Treat `.env`, passwords, keys, and deployment credentials as secrets even when they are for a demo. Never print or commit their values. `.env.example` may contain placeholders only.
- Do not describe this intentionally vulnerable teaching app as production-ready or suitable for real accounts, transactions, or personal information.

## Working in this repository

- Read the relevant challenge implementation and its documentation before changing behavior. Challenge names and intentional weaknesses are part of the teaching material.
- Preserve deliberate challenge behavior while maintaining unrelated app functionality. If a requested change could alter a challenge or its expected solution, explain that effect and follow the author's request.
- Keep challenge flags server-side until the existing challenge verification awards them. Do not move flags into public HTML, JavaScript, cookies, logs, or other clients unless explicitly asked.
- Keep bot navigation and challenge testing scoped to this app's local Docker services. Do not make the verifier accept arbitrary external URLs.
- Keep student-facing instructions clear about expected inputs, challenge outcomes, and reset behavior.
- Follow the existing PHP, plain JavaScript, Docker Compose, and Portuguese UI conventions where practical.
- Consult `README.md` for setup and verification instructions. Avoid destructive changes to application data or Docker volumes unless explicitly requested.
