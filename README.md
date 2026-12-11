# Test SAML IDP Docker

This is a wrapper around SimpleSAMLphp which provides a test SAML Identity Provider to use in Totara instances. It is
for testing the SAML2 connections only and should not be used in any production site.

We currently embed SimpleSAMLphp version **2.5.5**. If you'd like to test with the 1.19.7 line please checkout the latest `v1.x` tags.

## Configuration

| Variable      | Description                                                                     |
|---------------|---------------------------------------------------------------------------------|
| `LISTEN_PORT` | The port used to access the service. Defaults to `8089`.                        |
| `SITE_TITLE`  | Override the default site title, used when running multiple to tell them apart. |
| `HOST_FORWARD_PORTS` | Ports to forward to the Docker host, comma separated. See [Totara Sites on .localhost Names](#totara-sites-on-localhost-names). Defaults to `9485` in `docker-compose.yml`, unset otherwise. |

Everything else, such as certificates, signing and encryption, is set on the admin [IdP Settings](#idp-settings) page.
The `CERTIFICATES`, `ENCRYPTION` and `SIGNATURE_VALIDATION` environment variables are no longer used. The status and
settings pages warn when one is still set.

## Totara Sites on .localhost Names

The IdP fetches each service provider's metadata itself, so it has to reach the Totara site from inside the container.
Sites named like `test.totara.localhost` are a problem there: curl, and so PHP, always resolves `*.localhost` to the
container's own loopback and ignores `/etc/hosts` and `extra_hosts`.

`HOST_FORWARD_PORTS` fixes this. For each port listed, the container forwards `127.0.0.1:<port>` to the same port on the
Docker host, so `https://test.totara.localhost:9485` reaches the site on the host, with its own host name.

`docker-compose.yml` forwards `9485` by default. To forward other ports, for example Behat sites on port 80:

```shell
HOST_FORWARD_PORTS=9485,80 docker compose up -d dev
```

With `docker run`, add the host as well:

```shell
docker run --rm -p 8089:8089 -e LISTEN_PORT=8089 \
    --add-host host.docker.internal:host-gateway -e HOST_FORWARD_PORTS=9485 \
    simple-saml-test:local
```

A port equal to `LISTEN_PORT` is skipped. The container log lists each port it forwards.

## Getting Started

There is no published image - build it yourself from this repository.

```shell
# Build the image (the default target is the production stage)
git clone git@github.com:totara/simple-saml-test.git
cd simple-saml-test
docker build -t simple-saml-test:local .

# Start the service
docker run --rm -p 8089:8089 -e LISTEN_PORT=8089 \
  -v simple-saml-certs:/var/www/html/cert \
  -v simple-saml-sp-list:/var/www/metadata_storage \
  -it simple-saml-test:local
```

The two named volumes keep the IdP certificates, and the list of service providers and the
[IdP Settings](#idp-settings), across restarts and rebuilds. Without them every new container starts with the
certificates baked into the image, which change on every build, an empty service provider list and default settings. Any service provider holding the old IdP metadata then has to refresh it.

Rebuild whenever you pull this repository. To start again from scratch, remove the volumes with
`docker volume rm simple-saml-certs simple-saml-sp-list`.

Once started, you can access the service via `http://localhost:{LISTEN_PORT}` (defaults to 8089).

Open the site. The front page shows what the IdP will send (see [Status Page](#status-page)) and links to admin.
Log in as admin, and then navigate to Manage Service Providers. Change how the IdP behaves on IdP Settings.
Add any SP instances on the page there, the URL must be the full URL to your metadata (it does not fully validate).

Eg: `http://{YOUR_SP_INSTANCE}/path/to/metadata.php`

We currently do not support raw XML dumps, the SAML image must be able to download the metadata file from your Service Provider directly.
You can teach docker the IP address of your service if it isn't resolvable.

```shell
# Instance is running directly on the host machine
docker run --add-host={YOUR_SP_INSTANCE}:host-gateway ... -it simple-saml-test:local

# Instance is somewhere else, replace the domain & IP
docker run --add-host={YOUR_SP_INSTANCE}:{IP_OF_SITE} ... -it simple-saml-test:local
```

### Using Totara Docker Dev

If you're using Totara Docker Dev library, you can add this image to the service directly. Build it first, as above -
the tag below refers to your local build.

Create a new file called `saml.yml` and add it to the `custom` directory in your Totara docker project.

Add the following contents:

```yaml
version: "3.7"

services:
  saml2:
    image: simple-saml-test:local
    networks:
      - totara
    ports:
      - "8089:8089"
    environment:
      - LISTEN_PORT=8089
      - SITE_TITLE="Testing"
    volumes:
      - saml2-certs:/var/www/html/cert
      - saml2-sp-list:/var/www/metadata_storage

volumes:
  saml2-certs:
  saml2-sp-list:
```

Make sure you add `saml2` to your local hosts file, so it resolves in your browser.

Start the docker service using `t up saml2`.

Try and access `http://saml2:8089` and confirm you see the test environment.

*Important*: The URL that Totara and the URL that you access the site on via your browser must be the same.

The path to the metadata file depends on what SAML plugin you are using which is why it's not specified here.

## Custom Users

By default, there's a hard-coded list of users and attributes. However, you can provide your own PHP file via volumes and replace the user list with your own.

Create a new file called `custom-auth-sources.php` with the following structure:

```php
<?php

return [
// username:password => [array of attributes]
    'my_user:password1' => [
        'uid' => ['my_uid'],
        'username' => ['my_username'],
    ],
    'another:password' => [
        'uid' => ['another'],
        'username' => ['annie_example'],
        'firstname' => ['annie']
    ],
]
```

The `username:password` section applies to the IdP, while the internal array is what will be posted back to the SP.
In the example above, the `my_user` user is known as `my_username` or `my_uid` to the service provider and will never see `my_user`.

Once created, include it as a volume, such as:
`docker run ... -v /path/to/custom-auth-sources.php:/var/www/custom-auth-sources.php ... -it simple-saml-test:local`

## IdP Settings

Log in as admin and open **IdP Settings** from the admin menu (`/module.php/totara/settings`). Every setting below is
picked there, and applies to every service provider from the next request. Most of them can also be overridden for one
service provider, see [Per Service Provider Settings](#per-service-provider-settings).

Settings are saved to `idp-settings.json` in `/var/www/metadata_storage`, next to the service provider list, so they
last as long as that volume. Only values that differ from the default are saved. **Reset all settings** at the bottom
of the page removes them, along with every service provider's overrides, and so does removing the volume.

Precedence, highest first:

+ [`custom-saml20-idp-hosted.php`](#custom-idp-configuration). When it sets a key that a setting controls, the page
  says so next to that setting.
+ The service provider's own override.
+ The global setting.
+ The default.

### Certificates

The image ships three key pairs in `/var/www/html/cert`:

+ `server.crt` / `server.pem` - the normal key, valid for 10 years.
+ `new_server.crt` / `new_server.pem` - a second key, valid for 10 years.
+ `expired_server.crt` / `expired_server.pem` - valid for one day from when it was generated, so it reads as expired
  after that.

Any that are missing are generated when the container starts, so an empty volume or bind mount over the directory is
filled in on first start and then keeps those keys.

Pick which keys the IdP uses with **Signing certificates**:

| Value      | Metadata lists                                  | Signs with   |
|------------|-------------------------------------------------|--------------|
| `default`  | `server.crt`                                    | `server.crt` |
| `rollover` | `new_server.crt` first, then `server.crt`       | `server.crt` |
| `new`      | `new_server.crt`                                | `new_server.crt` |
| `expired`  | `expired_server.crt`                            | `expired_server.crt` |

`rollover` is the state an IdP is in part way through a key rollover. The certificate it signs with is listed second,
so it catches a service provider that only checks the first signing certificate in the metadata.

After changing it, refresh the IdP metadata in the service provider. The page reminds you when you save a change that
alters the IdP metadata: this one, Required signature validation and the NameID format.

Keys set in `custom-saml20-idp-hosted.php` override these one by one, for example to point at a certificate of your own
in a mounted cert directory.

### Signing

**What is signed** picks which parts of a response carry a signature:

| Value | Signs |
|-------|-------|
| Default | The response and the assertion. The assertion is left unsigned for a service provider whose metadata has `WantAssertionsSigned="false"`. |
| Response and assertion | Both, whatever the service provider's metadata says. |
| Response only | The response. The assertion is unsigned. |
| Assertion only | The assertion. The response is unsigned. |
| Nothing | Neither. A service provider should reject the login. |

**Signature algorithm** picks `rsa-sha1`, `rsa-sha256` (default), `rsa-sha384` or `rsa-sha512`. It is used for
responses, assertions and logout messages.

**Match the service provider** signs the response with the algorithm the service provider signed its AuthnRequest
with. For Totara that is the IdP's "Signing algorithm" setting, when "Sign authentication requests" is on. If the
AuthnRequest is unsigned, it uses the algorithm on the service provider's metadata signature (Totara's "Sign
metadata"), and if that is unsigned too, rsa-sha256. Logout messages from the IdP always use rsa-sha256 with Match,
because they are not tied to an AuthnRequest. The [service provider page](#service-provider-page) shows the algorithm
of the last AuthnRequest.

### Signature Validation

By default the IdP does not check the signatures on logout messages from service providers, so a service provider that
signs them wrongly still works. Pick how strict it is with **Check signatures on logout messages**:

| Value | What the IdP checks |
|-------|---------------------|
| Off (default) | Logout messages are never checked. AuthnRequests follow the service provider's metadata, see below. |
| On | Logout messages are checked when they carry a signature. Unsigned logout messages are still accepted. |
| Required | Logout messages must be signed, and the signature must be valid. |

AuthnRequests are the same in every mode. SimpleSAMLphp reads `AuthnRequestsSigned` from the service provider's metadata
and that wins over this IdP's settings. With `AuthnRequestsSigned="true"` every AuthnRequest must carry a valid
signature. With `AuthnRequestsSigned="false"` they are not checked at all, even when signed. Totara always publishes the
attribute, so for Totara it follows the "Sign authentication requests" setting on the IdP in Totara. Refresh the service
provider in Manage Service Providers after changing that setting. Only for a service provider whose metadata leaves the
attribute out does Required also make AuthnRequests need a signature.

Required also publishes `WantAuthnRequestsSigned="true"` in the IdP metadata, and Off and On publish `"false"`. Refresh
the IdP metadata in the service provider after moving to or from Required.

The IdP checks signatures with the signing certificate in the service provider's metadata, so refresh the service
provider in Manage Service Providers after it changes its certificate. A bad signature fails with `Unable to validate
signature on query string.` on the HTTP-Redirect binding and `Unable to validate Signature` on the HTTP-POST binding.
With Required, an unsigned logout message fails with `Validation of received messages enabled, but no signature found
on message.` `'validate.logout'`, `'validate.authnrequest'` and `'redirect.validate'` in
`custom-saml20-idp-hosted.php` win over this setting.

### Encryption

Assertions are sent unencrypted by default. Turn **Encrypt assertions** on to encrypt them.

With encryption on, the service provider's metadata must include an encryption certificate, otherwise every login
fails with `Missing encryption key for entity`. Set **Service provider without an encryption certificate** to "Send the
assertion unencrypted" to let those logins through instead.

**Encrypt the NameID** encrypts the NameID on its own, as an `<saml:EncryptedID>`. It works with assertion encryption
on or off, and also applies to logout requests from the IdP.

### Key Transport Algorithms

When an assertion is encrypted, the IdP generates a one-off session key to encrypt it with, then wraps that session key
with the SP's public key. The algorithm used for the wrapping is the *key transport* algorithm, and it is declared
separately from the block cipher that encrypts the assertion body.

SimpleSAMLphp only ever uses `rsa-oaep-mgf1p`, the XML Encryption 1.0 algorithm, which fixes both the OAEP digest and
the MGF1 hash to SHA-1. Hardened identity providers instead use the XML Encryption 1.1 `rsa-oaep`, which declares its
digest and MGF1 hash explicitly and is normally paired with SHA-256. An SP that assumes SHA-1 cannot decrypt those
assertions at all, so this image can be told to emit them.

Pick it with **Key transport** and **Block cipher**:

| Key transport | Sends |
|---|---|
| `stock` (default) | rsa-oaep-mgf1p, SHA-1, and always aes128-cbc whatever the block cipher says |
| `rsa-oaep sha256/sha256` | rsa-oaep, digest SHA-256, MGF1 SHA-256 |
| `rsa-oaep sha256/sha1` | rsa-oaep, digest SHA-256, MGF1 SHA-1 |
| `rsa-oaep sha1/sha1` | rsa-oaep, digest SHA-1, MGF1 SHA-1 |
| `rsa-oaep sha512/sha512` | rsa-oaep, digest SHA-512, MGF1 SHA-512 |
| `rsa-1_5` | rsa-1_5 |

The block cipher is `aes128-cbc`, `aes256-cbc`, `aes128-gcm` or `aes256-gcm` (default).

Assertion encryption must be on, otherwise nothing is encrypted and the choice has no effect.

For a combination the page does not offer, such as a sha384 digest, add a `key_transport` key to your
`custom-saml20-idp-hosted.php`. It wins over the page:

```php
return [
    'key_transport' => [
        'mode'   => 'rsa-oaep',   // 'stock' (default) leaves SimpleSAMLphp alone, 'rsa-1_5' see below
        'block'  => 'aes256-gcm', // aes128-cbc | aes256-cbc | aes128-gcm | aes256-gcm
        'digest' => 'sha256',     // OAEP digest: sha1 | sha256 | sha384 | sha512
        'mgf'    => 'sha256',     // MGF1 hash:   sha1 | sha256 | sha384 | sha512
    ],
];
```

SimpleSAMLphp ignores the unknown key, so it can sit alongside the rest of your IdP overrides. If you would rather keep
it separate, mount the same array on its own at `/var/www/key-transport.php`.

With an rsa-oaep key transport the `<xenc:EncryptedKey>` is emitted as:

```xml
<xenc:EncryptionMethod Algorithm="http://www.w3.org/2009/xmlenc11#rsa-oaep">
  <ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>
  <xenc11:MGF Algorithm="http://www.w3.org/2009/xmlenc11#mgf1sha256"/>
</xenc:EncryptionMethod>
```

Useful combinations when testing an SP:

| Setting | What it tells you |
|---|---|
| `stock` | The unchanged path. Always worth re-running as a regression check. |
| `rsa-oaep sha256/sha256` | The configuration hardened identity providers use. |
| `rsa-oaep sha1/sha1` | Control: isolates the digest from the algorithm URI, since only the URI changes from stock. |
| `rsa-oaep sha256/sha1` | The two hashes are declared separately and need not match. |

With `rsa-1_5` the session key is wrapped with RSA PKCS#1 v1.5 instead, and declared with no parameters:

```xml
<xenc:EncryptionMethod Algorithm="http://www.w3.org/2001/04/xmlenc#rsa-1_5"/>
```

There is no digest or MGF1 hash in that mode, the block cipher still applies. rsa-1_5 is deprecated, so this is for checking
what an SP does with it, not for a normal setup.

An SP that cannot handle a given combination usually reports only a generic decryption failure, because the algorithms
are negotiated in the ciphertext rather than the handshake. Expect to read the SP's own logs rather than anything the
IdP reports, and be wary of matching on a specific OpenSSL error code - OpenSSL's error queue is global, so a stale
entry is often what surfaces.

### NameID

**NameID format** picks the format of the `<saml:NameID>`:

| Value | Sends |
|-------|-------|
| Default | The format in the AuthnRequest's NameIDPolicy, then the one in the service provider's metadata, then transient. transient, persistent, emailAddress and unspecified get a value as below. Any other format falls back to transient. |
| transient | A random ID, new on every login. |
| persistent | A hash of `uid`, the IdP and the service provider, the same on every login. |
| emailAddress | The user's `email` (or `mail`) attribute. |
| unspecified | The user's `uid` (or `username`) attribute. |

Totara sends its "NameID format" setting as the NameIDPolicy, so with Default the IdP follows that setting.
Anything but Default ignores the AuthnRequest and the service provider's metadata. A user without the attribute gets a
transient NameID, and the IdP logs a notice.

The IdP metadata advertises the chosen format as its `<md:NameIDFormat>`, and transient for Default. Refresh the IdP
metadata in the service provider after changing it. See [Custom Users](#custom-users) for the attributes.

### Assertion

**Attribute NameFormat** sets the NameFormat on every attribute: `uri` (default), `basic` or `unspecified`.

**Assertion lifetime** sets how long the assertion is valid for, in seconds, from when it is issued. The default is
300. `NotBefore` is always 30 seconds before it is issued. Use a small value to test how the service provider handles
an expired assertion or clock skew.

### Service Provider Page

Each service provider on Manage Service Providers has a **Settings** link to its own page. It shows what the IdP read
from its metadata:

+ `WantAssertionsSigned`, `AuthnRequestsSigned` and `NameIDFormat`, and what the IdP does with each
+ each certificate, what it is used for, and when it expires
+ whether the metadata is signed, with which algorithm, and whether the signature checks out against a signing
  certificate in the same metadata. There is no trust anchor, so a valid signature does not say who signed it. It only
  shows that signing works, which is what Totara's "Sign metadata" setting needs testing for.
+ the signature algorithm of the last AuthnRequest from it, or that it was unsigned

Below that is the form for its own settings, see [Per Service Provider Settings](#per-service-provider-settings).

The metadata signature is checked when the metadata is fetched, because the IdP does not keep the raw XML. A service
provider added before this was in place shows "Unknown" until you refresh it.

The `example-userpass` auth source is `totara:UserPass`, which is `exampleauth:UserPass` plus a step that records the
AuthnRequest's signature algorithm. [Custom Users](#custom-users) work the same as before.

### Per Service Provider Settings

Each Totara IdP configuration is its own service provider here, so this is how to test several of them with different
settings at once. The [service provider page](#service-provider-page) has a form with every setting a service provider
can override. Each one starts as **Use global**, which follows the global setting as it changes. Pick a value to
override it for that service provider only. For the assertion lifetime, leave the box blank to use the global value.

These can be overridden: what is signed, signature algorithm (including Match), logout signature checks, assertion
encryption, key transport, block cipher, NameID format, NameID encryption, attribute NameFormat and assertion lifetime.

These are global only, because SimpleSAMLphp only reads them from the IdP: certificates, what to do with a service
provider without an encryption certificate, and the `WantAuthnRequestsSigned` the IdP publishes, which follows the
global logout signature check setting.

A service provider's logout signature check never changes how its AuthnRequests are checked. Those always follow the
`AuthnRequestsSigned` in its own metadata.

Manage Service Providers shows how many overrides each service provider has, and the status page lists them. **Use the
global settings for everything** on the service provider page removes its overrides, and so does deleting it.

### Status Page

The front page (`/module.php/totara/`) shows what the IdP will send right now: every global setting and where it came
from (`saved`, `custom-saml20-idp-hosted.php`, or nothing for the default), each service provider's overrides, the key
transport that will go on the wire, the entity ID, the number of service providers, and whether you are logged in at
the IdP.

It has links to the settings page, Manage Service Providers, admin, the IdP metadata and IdP logout. It needs no login,
and changes nothing.

## Custom IdP Configuration

To change the settings in `./metadata/saml20-idp-hosted.php` you can create a file called `custom-saml20-idp-hosted.php`.
Return an array of settings to override or merge into the `saml20-idp-hosted.php` main file. Its keys win over the
[IdP Settings](#idp-settings) page.

Once created, include it as a volume, such as:
`docker run ... -v /path/to/custom-saml20-idp-hosted.php:/var/www/custom-saml20-idp-hosted.php ... -it simple-saml-test:local`

## Developing This Image

* Fork this repo, create a new branch and make the change.
* Test using the built-in docker image with docker-compose, you can run `docker-compose up --build dev` to run the dev version with the config/metadata/modules folders volumed in (
  real time changes).
* Once everything is all good, test with the prod version `docker-compose up --build prod`.
* If it is all good, submit a pull request for the change.

## Updating SimpleSAMLphp library

* Fork this repo, create a new branch
* Edit the Dockerfile and change the `SAML_VERSION` build argument to the new version you want to include
* Check any upgrade notes about things that must change, specifically look for changes that impact modules, hooks or the idp-hosted or idp-remote files.
* Refresh `patches/key-transport.patch` if the build fails applying it. It patches `vendor/simplesamlphp/saml2-legacy`. It is applied with `--fuzz=0` on purpose, so a moved context line breaks the build instead of silently dropping the key transport hook.
* Test using the built-in docker image with docker-compose, you can run `docker-compose up --build dev` to run the dev version with the config/metadata/modules folders volumed in (
  real time changes).
* Once everything is all good, test with the prod version `docker-compose up --build prod`.
* If it is all good, submit a pull request for the change.
