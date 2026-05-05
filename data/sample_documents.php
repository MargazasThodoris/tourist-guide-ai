<?php

/**
 * Sample tourist documents for the RAG knowledge base.
 *
 * In production, replace or supplement these with data from:
 *   - Your CMS / travel database
 *   - Trip Advisor / Google Places scrapes
 *   - PDF brochures (parsed with pdftotext)
 *   - Markdown guide files
 */
return [

    // ------------------------------------------------------------------ PARIS
    [
        'id'       => 'paris-eiffel-tower',
        'title'    => 'Eiffel Tower – Paris, France',
        'category' => 'attraction',
        'location' => 'Paris',
        'country'  => 'France',
        'tags'     => ['landmark', 'iconic', 'must-see', 'viewpoint'],
        'source'   => 'internal-guides',
        'content'  => <<<TEXT
        The Eiffel Tower is Paris's most iconic landmark and one of the most visited monuments
        in the world. Built by Gustave Eiffel for the 1889 World's Fair, it stands 330 metres
        tall on the Champ de Mars.

        Opening hours: 9:00 AM – 12:45 AM daily (last lift at midnight).
        Tickets: Summit €29.40 adults, €14.70 children (2–11). Book online to skip queues.

        Tips for visiting:
        - Buy tickets in advance at ticket.paris-eiffel-tower.com to avoid long queues.
        - Arrive at opening time or late evening for smaller crowds.
        - The second floor restaurant, Le Jules Verne, offers a Michelin-starred dining
          experience with panoramic views – book weeks ahead.
        - The tower sparkles for 5 minutes on the hour every night until 1:00 AM – an
          unmissable spectacle best viewed from Trocadéro.

        Getting there: Metro lines 6 and 9 (Trocadéro stop), or RER C (Champ de Mars stop).
        TEXT,
    ],

    [
        'id'       => 'paris-louvre',
        'title'    => 'The Louvre Museum – Paris, France',
        'category' => 'museum',
        'location' => 'Paris',
        'country'  => 'France',
        'tags'     => ['museum', 'art', 'history', 'mona-lisa'],
        'source'   => 'internal-guides',
        'content'  => <<<TEXT
        The Louvre is the world's largest art museum and a historic monument in Paris.
        Housed in the Louvre Palace, it holds over 380,000 objects and displays 35,000 works
        of art including Leonardo da Vinci's Mona Lisa and the Venus de Milo.

        Opening hours: 9:00 AM – 6:00 PM, closed Tuesdays. Friday late opening until 9:45 PM.
        Tickets: €22 adults, free for visitors under 18 and EU residents under 26.

        Must-see collections:
        - Denon Wing: Mona Lisa (Room 711), Winged Victory of Samothrace
        - Sully Wing: Venus de Milo, Egyptian Antiquities
        - Richelieu Wing: Dutch and Flemish paintings, Napoleon III Apartments

        Practical tips:
        - Allocate at least 3–4 hours; a full exploration takes several days.
        - Enter via the Richelieu Passage (for pre-booked tickets) to avoid queues.
        - The museum is enormous – download the app or grab a map at the entrance.
        - Wednesday and Friday evenings are quieter than weekend mornings.
        TEXT,
    ],

    // ------------------------------------------------------------------ BARCELONA
    [
        'id'       => 'barcelona-sagrada-familia',
        'title'    => 'Sagrada Família – Barcelona, Spain',
        'category' => 'attraction',
        'location' => 'Barcelona',
        'country'  => 'Spain',
        'tags'     => ['landmark', 'architecture', 'gaudi', 'church', 'unesco'],
        'source'   => 'internal-guides',
        'content'  => <<<TEXT
        The Sagrada Família is Antoni Gaudí's masterpiece and Barcelona's most visited monument.
        Still under construction since 1882, this UNESCO World Heritage basilica blends Gothic
        and Art Nouveau styles in a breathtaking way.

        Opening hours: 9:00 AM – 8:00 PM (April–September), closes 6:00 PM in winter.
        Tickets: Basic €26, with tower access €36–€44. Always book online in advance.

        Highlights:
        - Nativity Façade (east): Gaudí's original, more ornate stonework.
        - Passion Façade (west): Angular, modern interpretation by Josep Subirachs.
        - Interior: Luminous forest of columns with stunning stained-glass light effects.
        - Museum & crypt: Learn about Gaudí's life and the construction history.

        Best visiting times:
        - Morning (9:00–10:00 AM) for the best stained-glass light on the Nativity side.
        - Afternoon light illuminates the Passion Façade beautifully.

        Getting there: Metro L2/L5, stop Sagrada Família. A 20-minute walk from Plaça de Catalunya.
        TEXT,
    ],

    [
        'id'       => 'barcelona-food-guide',
        'title'    => 'Barcelona Food & Dining Guide',
        'category' => 'food',
        'location' => 'Barcelona',
        'country'  => 'Spain',
        'tags'     => ['food', 'restaurants', 'tapas', 'seafood', 'markets'],
        'source'   => 'internal-guides',
        'content'  => <<<TEXT
        Barcelona is a world-class food destination combining Catalan traditions with
        avant-garde gastronomy.

        Must-eat dishes:
        - Pa amb tomàquet: Bread rubbed with tomato and olive oil – the Catalan staple.
        - Patatas bravas: Fried potatoes with spicy or aioli sauce.
        - Fideuà: Noodle paella cooked in a seafood broth (try it at Barceloneta beach).
        - Crema catalana: The original crème brûlée.

        Best markets:
        - La Boqueria (La Rambla): Iconic covered market; best visited before 10:00 AM.
        - Mercat de Santa Caterina (El Born): Less touristy, stunning Gaudí-inspired roof.
        - Mercat de l'Abaceria (Gràcia): Local favourite for fresh produce.

        Top dining areas:
        - El Born / Sant Pere: Trendy tapas bars and innovative restaurants.
        - Barceloneta: Classic seafood – try suquet de peix (fish stew).
        - Gràcia: Bohemian neighbourhood with authentic local eateries.
        - Eixample: Upscale dining and Michelin-starred restaurants.

        Meal times: Lunch 2:00–4:00 PM, Dinner 9:00–11:00 PM. Eating earlier marks you as
        a tourist. Tapas bars peak between 7:00–9:00 PM.
        TEXT,
    ],

    // ------------------------------------------------------------------ TOKYO
    [
        'id'       => 'tokyo-senso-ji',
        'title'    => 'Senso-ji Temple – Asakusa, Tokyo, Japan',
        'category' => 'attraction',
        'location' => 'Tokyo',
        'country'  => 'Japan',
        'tags'     => ['temple', 'history', 'culture', 'asakusa', 'shinto'],
        'source'   => 'internal-guides',
        'content'  => <<<TEXT
        Senso-ji is Tokyo's oldest and most significant Buddhist temple, located in the
        historic Asakusa district. Founded in 628 AD, it draws over 30 million visitors
        per year and is the most visited spiritual site in the world.

        Opening hours: Grounds open 24 hours. Main hall 6:00 AM – 5:00 PM (Oct–Mar 6:30 AM).
        Admission: Free.

        Key areas:
        - Kaminarimon (Thunder Gate): The iconic red lantern gate – perfect for photos.
        - Nakamise-dori: 250-metre shopping street selling traditional crafts and snacks.
        - Main hall (Hondo): Houses the golden image of Kannon, goddess of mercy.
        - Five-storied Pagoda: Reconstructed in 1973; dominates the skyline.
        - Asakusa Shrine: Adjacent Shinto shrine; best during Sanja Matsuri festival (May).

        Practical tips:
        - Visit at dawn (6:00–7:00 AM) for an almost crowd-free experience.
        - Try ningyo-yaki (small cakes) and ningyo (dolls) from street stalls.
        - Rent a rickshaw (jinrikisha) for a guided tour of the neighbourhood.
        - Combine with Sumida River cruise or Tokyo Skytree (10-minute walk).
        TEXT,
    ],

    [
        'id'       => 'tokyo-travel-tips',
        'title'    => 'Tokyo Practical Travel Tips',
        'category' => 'practical',
        'location' => 'Tokyo',
        'country'  => 'Japan',
        'tags'     => ['tips', 'transport', 'etiquette', 'money', 'wi-fi'],
        'source'   => 'internal-guides',
        'content'  => <<<TEXT
        Tokyo is one of the world's most visitor-friendly cities, but a little preparation
        goes a long way.

        Transportation:
        - Get a Suica or Pasmo IC card (from any airport vending machine) for seamless
          travel on trains, subways, and buses. Also works at convenience stores.
        - JR Pass: Worth buying if you plan day trips to Kyoto, Nikko, or Kamakura.
        - Taxis are expensive; trains are almost always faster and cheaper.

        Money:
        - Japan remains largely cash-based. ATMs at 7-Eleven and Japan Post accept
          foreign cards 24/7.
        - Budget ¥4,000–¥6,000/day for food eating at local spots and convenience stores.

        Wi-Fi & communication:
        - Rent a pocket Wi-Fi at the airport (book online before arrival).
        - Free Wi-Fi available at most convenience stores, stations, and tourist spots.

        Etiquette:
        - Don't eat or drink while walking (except at festivals).
        - Speak quietly on public transport; phone calls are frowned upon.
        - Remove shoes when entering traditional restaurants with tatami seating.
        - Carry cash for small restaurants and shrines.

        Best times to visit:
        - Spring (March–May): Cherry blossom season – book accommodation 6+ months ahead.
        - Autumn (October–November): Brilliant foliage, comfortable temperatures.
        - Avoid Golden Week (late April – early May) for fewer crowds.
        TEXT,
    ],

    // ------------------------------------------------------------------ NEW YORK
    [
        'id'       => 'nyc-central-park',
        'title'    => 'Central Park – New York City, USA',
        'category' => 'attraction',
        'location' => 'New York City',
        'country'  => 'USA',
        'tags'     => ['park', 'outdoor', 'nature', 'iconic', 'free'],
        'source'   => 'internal-guides',
        'content'  => <<<TEXT
        Central Park is an 843-acre urban oasis in the heart of Manhattan and one of
        the most visited city parks in the world with over 42 million visitors annually.

        Opening hours: 6:00 AM – 1:00 AM daily. Admission: Free.

        Top highlights:
        - Bethesda Terrace & Fountain: The park's centrepiece and most photographed spot.
        - The Mall: A promenade lined with American elms – NYC's only remaining elm grove.
        - Strawberry Fields: Memorial garden for John Lennon near West 72nd Street.
        - Bow Bridge: Cast-iron bridge with a beautiful lake reflection for photos.
        - The Ramble: 36-acre woodland popular with birdwatchers (200+ species spotted).
        - Belvedere Castle: Free entry; great views of the Great Lawn.

        Activities:
        - Rent a rowboat or pedal boat at the Loeb Boathouse (April–November).
        - Rent a bike from Citi Bike stations around the park perimeter.
        - Free Shakespeare in the Park performances at the Delacorte Theater (summer).
        - Ice skating at Wollman Rink (November–March).

        Getting there: Multiple subway entrances along 5th Ave (E/F/M lines) and
        Central Park West (B/C lines). All subway stops from 59th to 110th Street.
        TEXT,
    ],
];
