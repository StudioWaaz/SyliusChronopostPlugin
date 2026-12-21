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

Then configure your new Chronopost gateway 

## Shipping costs from your Chronopost rates

The plugin adds a **Chronopost (rates by weight bracket)** shipping calculator, to charge the rates of your Chronopost
or Chronofresh contract. Choose it on a shipping method, then set, for each channel:

- the price per parcel of each weight bracket ("up to 1 kg", "up to 3 kg"…), as many brackets as your contract has;
- the weight of the packaging, added to the products of each parcel (the isothermal box and its cold packs for
  Chronofresh);
- the weight counted for a product variant without a weight, and the unit of the weights set on the variants;
- the fuel surcharge, in percent of the bracket prices, and a fee per parcel (security fee, handling…), added after it.

A parcel costs the price of the first bracket its weight, packaging included, does not exceed. A shipment heavier than
the heaviest bracket is split into parcels of the heaviest bracket, each with its own packaging, plus one with the
rest: with brackets up to 30 kg, 40 kg of products and a 0.8 kg box make a 30 kg parcel and an 11.6 kg one.

To stop offering a method above a weight (a relay point offer limited to 20 kg), add the **Total weight less than or
equal** rule to the shipping method: it weighs the products only, so leave room for the packaging (19.2 kg for 20 kg
with a 0.8 kg box).
