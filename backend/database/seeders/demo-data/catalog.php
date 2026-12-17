<?php

/*
| 50 demo advertisements for MarketDemoSeeder (32 products and 18 services).
| Each entry: type, category (exact name from CategorySeeder), title, description,
| price in AFN (null = "contact me", services only), province (exact name from
| LocationSeeder) and the picture file in demo-data/images/.
|
| To use your own real photo, replace the file with the same name (JPG, PNG or WebP,
| at most 4000 x 4000 pixels) and run the seeder again on a fresh database.
*/

return [
    ['product', 'Electronics', 'Laptop, 15 inch, 8 GB memory, 256 GB SSD', 'Used for one year and works perfectly. Comes with the charger and a carry bag. Battery lasts about four hours.', 32000, 'Kabul', '01-laptop-15-inch-8-gb-memory-256-gb-ssd.jpg'],
    ['product', 'Electronics', 'Smartphone, 128 GB, dual SIM', 'Clean phone with no cracks on the screen. Includes the box, charger and a protective case.', 14500, 'Herat', '02-smartphone-128-gb-dual-sim.jpg'],
    ['product', 'Electronics', 'LED television, 43 inch', 'Sharp picture and built-in satellite receiver. Bought last year, selling because we are moving.', 21000, 'Balkh', '03-led-television-43-inch.jpg'],
    ['product', 'Electronics', 'Solar panel, 200 W, with charge controller', 'Good for lights, a fan and phone charging when the grid is off. Cables included.', 9500, 'Kandahar', '04-solar-panel-200-w-with-charge-controller.jpg'],
    ['product', 'Electronics', 'Wireless headphones', 'Comfortable fit, about 20 hours of battery. Used for three months only.', 1800, 'Nangarhar', '05-wireless-headphones.jpg'],
    ['product', 'Electronics', 'Home generator, 5 kW, petrol', 'Starts on the first pull and runs quietly. Serviced last month. Buyer can test it before paying.', 48000, 'Kunduz', '06-home-generator-5-kw-petrol.jpg'],
    ['product', 'Vehicles', 'Family sedan, 2012, automatic', 'One careful owner, new tyres, air conditioning works. Documents are complete and ready to transfer.', 650000, 'Kabul', '07-family-sedan-2012-automatic.jpg'],
    ['product', 'Vehicles', 'Motorcycle, 125 cc, 2020', 'Low mileage and regular oil changes. A good everyday bike for the city.', 78000, 'Herat', '08-motorcycle-125-cc-2020.jpg'],
    ['product', 'Vehicles', 'Mountain bicycle, 21 speeds', 'Strong frame, new brakes. Suitable for hills and rough roads.', 6500, 'Bamyan', '09-mountain-bicycle-21-speeds.jpg'],
    ['product', 'Vehicles', 'Pickup truck, 2008, diesel', 'Reliable work truck. Engine overhauled this year. Can carry about one tonne.', 520000, 'Helmand', '10-pickup-truck-2008-diesel.jpg'],
    ['product', 'Real estate', 'Two-bedroom apartment for rent', 'Second floor, bright rooms, water and electricity connected. Price is per month. Close to the bus road.', 15000, 'Kabul', '11-two-bedroom-apartment-for-rent.jpg'],
    ['product', 'Real estate', 'Plot of land, 300 square metres', 'Flat plot with a clear road access and a boundary wall on two sides. Papers are ready.', 1800000, 'Parwan', '12-plot-of-land-300-square-metres.jpg'],
    ['product', 'Real estate', 'Shop for rent in the main bazaar', 'Ground-floor shop with a steel shutter and electricity. Price is per month. Busy street.', 20000, 'Balkh', '13-shop-for-rent-in-the-main-bazaar.jpg'],
    ['product', 'Home and furniture', 'Sofa set, five seats', 'Comfortable and in good condition, with a matching cover. Buyer arranges transport.', 24000, 'Kabul', '14-sofa-set-five-seats.jpg'],
    ['product', 'Home and furniture', 'Handmade wool carpet, 3 by 4 metres', 'Traditional pattern in deep red and blue. Tightly knotted and clean.', 35000, 'Balkh', '15-handmade-wool-carpet-3-by-4-metres.jpg'],
    ['product', 'Home and furniture', 'Dining table with six chairs', 'Solid wood. Small marks on one chair, otherwise very good.', 18000, 'Herat', '16-dining-table-with-six-chairs.jpg'],
    ['product', 'Home and furniture', 'Gas stove, four burners', 'Works well, with a new gas hose. Easy to clean.', 7000, 'Kandahar', '17-gas-stove-four-burners.jpg'],
    ['product', 'Home and furniture', 'Wooden wardrobe, three doors', 'Large space with a mirror on the middle door. Can be taken apart for moving.', 15000, 'Nangarhar', '18-wooden-wardrobe-three-doors.jpg'],
    ['product', 'Clothing', 'Traditional embroidered dress, size M', 'Hand embroidery on the chest and sleeves. Worn only once at a family event.', 4500, 'Kandahar', '19-traditional-embroidered-dress-size-m.jpg'],
    ['product', 'Clothing', 'Men\'s leather jacket, size L', 'Soft leather, warm lining, zip works smoothly. Looks almost new.', 6500, 'Kabul', '20-men-s-leather-jacket-size-l.jpg'],
    ['product', 'Clothing', 'Children\'s winter boots, size 32', 'Waterproof and warm. Used for one season.', 1200, 'Bamyan', '21-children-s-winter-boots-size-32.jpg'],
    ['product', 'Clothing', 'Women\'s embroidered shawl', 'Light wool with bright thread work. A good gift.', 2200, 'Herat', '22-women-s-embroidered-shawl.jpg'],
    ['product', 'Agriculture', 'Saffron, 100 grams', 'Deep red threads from this year\'s harvest. Sealed in a glass jar.', 4500, 'Herat', '23-saffron-100-grams.jpg'],
    ['product', 'Agriculture', 'Pomegranates, 20 kg box', 'Sweet and juicy, picked this week. Price is for the whole box.', 2200, 'Kandahar', '24-pomegranates-20-kg-box.jpg'],
    ['product', 'Agriculture', 'Walnut and almond mix, 5 kg', 'Fresh and dry, cleaned by hand. Packed in a cloth bag.', 3200, 'Panjshir', '25-walnut-and-almond-mix-5-kg.jpg'],
    ['product', 'Agriculture', 'Water pump for irrigation', 'Petrol pump that moves a lot of water for small farms. Spare parts available.', 11000, 'Kunduz', '26-water-pump-for-irrigation.jpg'],
    ['product', 'Books and education', 'University mathematics textbook set', 'Four books in good shape with a few pencil notes. Ideal for first-year students.', 1500, 'Kabul', '27-university-mathematics-textbook-set.jpg'],
    ['product', 'Books and education', 'English grammar and vocabulary books', 'Three books with exercises and answers. No writing inside.', 900, 'Herat', '28-english-grammar-and-vocabulary-books.jpg'],
    ['product', 'Books and education', 'School science books, grade 10', 'Complete set for the year. Clean covers.', 700, 'Balkh', '29-school-science-books-grade-10.jpg'],
    ['product', 'Other products', 'Handmade lapis lazuli necklace', 'Natural deep blue stones on a silver-coloured chain. Comes in a small box.', 5500, 'Badakhshan', '30-handmade-lapis-lazuli-necklace.jpg'],
    ['product', 'Other products', 'Handwoven kilim bag', 'Strong shoulder bag with a zip and an inner pocket. Made by a local family.', 1800, 'Faryab', '31-handwoven-kilim-bag.jpg'],
    ['product', 'Other products', 'Electric heater, 2000 W', 'Two heat settings and a safety switch. Warms a small room fast.', 2400, 'Kabul', '32-electric-heater-2000-w.jpg'],
    ['service', 'Construction and repair', 'House painting and plastering', 'Careful work inside and outside. Free visit to measure the walls. The price is per room, from.', 3000, 'Kabul', '33-house-painting-and-plastering.jpg'],
    ['service', 'Construction and repair', 'Plumbing and water pipe repair', 'Leaks, taps, toilets and water tanks. I come the same day when possible. Price is per visit.', 800, 'Kabul', '34-plumbing-and-water-pipe-repair.jpg'],
    ['service', 'Construction and repair', 'Electrician for home wiring', 'Sockets, lights and fuse boxes, done safely. Over ten years of experience.', 1000, 'Herat', '35-electrician-for-home-wiring.jpg'],
    ['service', 'Construction and repair', 'Solar panel installation', 'Planning and installing panels, batteries and a controller. Contact me with your roof size and needs.', null, 'Kandahar', '36-solar-panel-installation.jpg'],
    ['service', 'Education and tutoring', 'English tutoring for school students', 'Small groups, speaking practice and homework help. Price is per month for three lessons a week.', 3000, 'Kabul', '37-english-tutoring-for-school-students.jpg'],
    ['service', 'Education and tutoring', 'Mathematics lessons for the university entrance exam', 'Step-by-step explanations and practice tests. Price is per month.', 3500, 'Herat', '38-mathematics-lessons-for-the-university-e.jpg'],
    ['service', 'Education and tutoring', 'Computer basics course for beginners', 'Typing, email, documents and safe internet use. Evening class of eight people.', 2500, 'Balkh', '39-computer-basics-course-for-beginners.jpg'],
    ['service', 'Transport and delivery', 'Door-to-door delivery in the city', 'Parcels and documents delivered within a few hours. Price is per delivery.', 300, 'Kabul', '40-door-to-door-delivery-in-the-city.jpg'],
    ['service', 'Transport and delivery', 'Minibus rental for weddings and trips', 'Clean minibus with a careful driver. Seats 14 people. Price is per day.', 8000, 'Nangarhar', '41-minibus-rental-for-weddings-and-trips.jpg'],
    ['service', 'Transport and delivery', 'Furniture moving with a truck', 'Two workers and a covered truck. Price depends on distance; this is the starting price.', 4500, 'Herat', '42-furniture-moving-with-a-truck.jpg'],
    ['service', 'IT and design', 'Website design for small businesses', 'Simple and fast websites that work on phones. Includes a contact form. Price is the starting price.', 25000, 'Kabul', '43-website-design-for-small-businesses.jpg'],
    ['service', 'IT and design', 'Logo and poster design', 'Clear designs for shops, schools and events. Two changes included.', 2000, 'Herat', '44-logo-and-poster-design.jpg'],
    ['service', 'IT and design', 'Phone and laptop repair', 'Screens, batteries and software problems. Contact me with the model and the fault.', null, 'Balkh', '45-phone-and-laptop-repair.jpg'],
    ['service', 'Health and beauty', 'Home haircut and grooming visit', 'I come to your home with all tools. Clean and quick. Price is per person.', 500, 'Kabul', '46-home-haircut-and-grooming-visit.jpg'],
    ['service', 'Health and beauty', 'Hairdresser for women, at home', 'Hair styling and makeup for family events. Book a few days before.', 3000, 'Herat', '47-hairdresser-for-women-at-home.jpg'],
    ['service', 'Cleaning', 'Carpet and sofa cleaning', 'Deep cleaning with a machine and a gentle soap. Dry in one day. Price is per carpet.', 1500, 'Kabul', '48-carpet-and-sofa-cleaning.jpg'],
    ['service', 'Cleaning', 'Office and shop cleaning, weekly', 'Reliable weekly cleaning with our own supplies. Price is per month.', 6000, 'Kandahar', '49-office-and-shop-cleaning-weekly.jpg'],
    ['service', 'Other services', 'Translation: Dari, Pashto and English', 'Letters, certificates and short documents. Fast and accurate. Price is per page.', 400, 'Kabul', '50-translation-dari-pashto-and-english.jpg'],
];
