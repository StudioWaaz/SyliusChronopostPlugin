<p align="center">
    <a href="https://sylius.com" target="_blank">
        <img src="https://demo.sylius.com/assets/shop/img/logo.png" />
    </a>
</p>

<h1 align="center">Waaz Sylius Chronopost Plugin</h1>

<p align="center">Create Chronopost shipping labels in Sylius .</p>
<p align="center">/!\ Currently in alpha /!\</p>

## Quickstart

Install & configure [BitBagCommerce / SyliusShippingExportPlugin](https://github.com/BitBagCommerce/SyliusShippingExportPlugin). <br> 
Install & configure [Setono / SyliusPickupPointPlugin](https://github.com/Setono/SyliusPickupPointPlugin).


```
$ composer require waaz/chronopost-plugin
```

Add plugin dependencies to your `config/bundles.php` file:

```php
return [
  // ...
  Waaz\SyliusChronopostPlugin\WaazSyliusChronopostPlugin::class => ['all' => true],
];
```

Then configure your new Chronopost gateway in the admin.

## Chronopost account

By default, the account number and the password are set in the Chronopost gateway, in the admin: they are stored **in
clear text in the database**. Set them in the configuration instead, for example with environment variables:

```yaml
# config/packages/waaz_sylius_chronopost.yaml
waaz_sylius_chronopost:
    labels:
        account_number: '%env(CHRONOPOST_ACCOUNT_NUMBER)%'
        password: '%env(CHRONOPOST_PASSWORD)%'
        # sub_account: '%env(CHRONOPOST_SUB_ACCOUNT)%' # optional
```

```dotenv
# .env.local
CHRONOPOST_ACCOUNT_NUMBER=XXXXXXXX
CHRONOPOST_PASSWORD=XXXXXX
```

The configured account is used for every label, and its fields are no longer shown in the gateway form. To use several
Chronopost accounts, keep them in the gateway.

If the gateway already stores an account:

1. add the configuration above;
2. save the Chronopost gateway again in the admin, which removes the account from the database;
3. change the Chronopost password, as the previous one is still in the backups of your database.
