<p align="center">
  <img src="assets/banner.svg" alt="rz.pe registrar module for WHMCS" width="100%">
</p>

<p align="center">
  <a href="https://github.com/indiahost-co/whmcs-rzpe/releases/latest"><img src="https://img.shields.io/github/v/release/indiahost-co/whmcs-rzpe?label=release&color=2456e5&style=flat-square" alt="Latest release"></a>
  <img src="https://img.shields.io/badge/WHMCS-7.10%20%7C%208.x-7c3aed?style=flat-square" alt="WHMCS 7.10 and 8.x">
  <img src="https://img.shields.io/badge/PHP-7.2%2B-db2777?style=flat-square" alt="PHP 7.2+">
  <a href="https://api.rz.pe/"><img src="https://img.shields.io/badge/API-docs-0891b2?style=flat-square" alt="API docs"></a>
</p>

<p align="center">
  <b>Register, renew, transfer and manage <code>.rz.pe</code> domains straight from WHMCS.</b><br>
  Built and maintained by the rz.pe Registry, operated by IndiaHost Cloud Technologies OPC Private Limited.
</p>

<p align="center">
  <a href="#-installation">Installation</a> ·
  <a href="#-configuration">Configuration</a> ·
  <a href="#-features">Features</a> ·
  <a href="#-faq">FAQ</a> ·
  <a href="#-support">Support</a>
</p>

---

## ✨ Features

| | Feature | What it does |
|:-:|---|---|
| 🌐 | **Register** | Instant registration, charged from your prepaid rz.pe wallet |
| 🔁 | **Renew and transfer** | Renewals, incoming transfers with auth code, and transfer status sync |
| 🧭 | **Nameservers** | Up to 13 nameservers, plus private nameservers (glue records) under the domain |
| 🛡️ | **WHOIS privacy** | On by default, or only when the customer orders ID Protection. Toggle any time |
| 🔒 | **Transfer lock** | Lock new domains automatically and let customers lock or unlock from the client area |
| 👤 | **Contacts** | Registrant, admin, tech and billing contacts, editable from WHMCS |
| 🔑 | **EPP code** | Customers can fetch their auth code from the client area |
| 🔄 | **Daily sync** | Expiry dates and status pulled from the registry by the WHMCS domain sync cron |
| 🧪 | **Test connection** | Checks your API key and IP whitelist right from the registrar settings |

## 🔧 How it works

<p align="center">
  <img src="assets/flow.svg" alt="WHMCS to rz.pe Registry flow" width="100%">
</p>

The module talks to the rz.pe Reseller API at `https://api.rz.pe/v1` over HTTPS. Every call uses your API key and comes from your WHMCS server IP, which must be on the key's allowed list.

## 📋 Requirements

- An approved **rz.pe reseller account**. Apply at [nic.rz.pe/apply.php](https://nic.rz.pe/apply.php)
- **WHMCS 7.10 or 8.x**
- **PHP 7.2 or newer** with the `curl` and `json` extensions
- Funds in your reseller wallet. The registry is prepaid, so a registration fails if the balance is too low

## 📦 Installation

1. Download the latest zip from [**Releases**](https://github.com/indiahost-co/whmcs-rzpe/releases/latest), or clone this repo.
2. Upload the `modules/registrars/rzpe` folder into your WHMCS root, so you end up with:
   ```
   whmcs/
   └── modules/
       └── registrars/
           └── rzpe/
               ├── rzpe.php
               ├── whmcs.json
               ├── logo.png
               └── lib/RzpeApi.php
   ```
3. In WHMCS go to **Configuration → System Settings → Domain Registrars**, find **rz.pe Registry** and click **Activate**.

## ⚙️ Configuration

### 1. Create an API key

In your reseller panel at [nic.rz.pe/reseller](https://nic.rz.pe/reseller/) open **API keys**, create a key and add your **WHMCS server IP** to its allowed IPs. The full key is shown only once and looks like:

```
rzk_xxxxxxxxxxxxxxxx.secret
```

### 2. Fill in the module settings

| Setting | Default | Notes |
|---|---|---|
| **API Key** | | Paste the full key |
| **API URL** | `https://api.rz.pe/v1` | Leave as is |
| **Privacy for every domain** | On | Untick to hide contact details only when the customer orders ID Protection |
| **Lock new domains** | On | Turns on the transfer lock right after registration and transfer |

Save, then click **Test Connection** (WHMCS 8). A green message means the key and IP are good.

### 3. Add the `.rz.pe` extension

1. Go to **Configuration → System Settings → Domain Pricing** and add `.rz.pe`.
2. Set **Auto Registration** to **rz.pe Registry**.
3. Tick **DNS Management**, **Email Forwarding** only if you offer them, and **ID Protection** if you want customers to choose privacy. You can price ID Protection at 0.
4. Set your selling prices for register, renew and transfer.

### 4. Turn on sync

Make sure the WHMCS cron is running and **Domain Sync** is enabled under **Configuration → System Settings → Automation Settings**. Expiry dates and status then stay in step with the registry.

## 🖱️ Admin tools

On a domain in WHMCS admin you also get:

- **Sync from registry**: pulls the latest expiry date, status and nameservers on demand
- Register, modify and delete **private nameservers** (glue)
- **Request delete**, which sends the domain to redemption at the registry

## ❓ FAQ

<details>
<summary><b>Registration fails with "insufficient balance"</b></summary>
<br>
The registry is fully prepaid. Add funds from <b>Billing</b> in your reseller panel and try again.
</details>

<details>
<summary><b>Test Connection says the IP is not allowed</b></summary>
<br>
Add the public IP of your WHMCS server to the API key in the reseller panel. If your server has both IPv4 and IPv6, add both.
</details>

<details>
<summary><b>Why is a 1, 2 or 3 character name not available?</b></summary>
<br>
Names of 1 to 3 characters are premium and are allocated by the registry on request. Open a ticket from your reseller panel to ask for one.
</details>

<details>
<summary><b>I upgraded from an older version and privacy is not on</b></summary>
<br>
WHMCS only fills a setting's default when the module is first activated. Open the module settings, tick <b>Privacy for every domain</b> and save.
</details>

## 🆙 Upgrading

Upload the new `modules/registrars/rzpe` folder over the old one. Your settings stay in WHMCS. See [CHANGELOG.md](CHANGELOG.md) for what changed.

## 💬 Support

| | |
|---|---|
| 🎫 Reseller tickets | From your [reseller panel](https://nic.rz.pe/reseller/) |
| 📘 API docs | [api.rz.pe](https://api.rz.pe/) |
| 🌍 Registry | [nic.rz.pe](https://nic.rz.pe/) |
| 🚩 Abuse | [nic.rz.pe/report-abuse.php](https://nic.rz.pe/report-abuse.php) |

Found a bug in the module? [Open an issue](https://github.com/indiahost-co/whmcs-rzpe/issues).

---

<p align="center">
  <img src="assets/logo.png" alt="rz.pe" height="36"><br>
  <sub>© 2026 IndiaHost Cloud Technologies OPC Private Limited. rz.pe Registry.</sub>
</p>
