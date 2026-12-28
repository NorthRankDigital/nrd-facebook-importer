<?php
/**
 * Invented listings for a made-up venue, "The Copper Lantern" (page 42).
 * Each pair: what it is, the truth ('same' or 'different'), and the two listings.
 * A listing is array(owner, name, start, more). Owner '' means Facebook named none.
 */

$venue = '42';
$trio = array('501', 'The Blue Trio');
$quiz = array('502', 'Quiz Kings');
$comedy = array('503', 'Riverbend Comedy Club');
$dance = array('504', 'Two Left Feet Dance Co');
$makers = array('505', 'Northside Makers Market');
$soup = array('506', 'Harbor Food Bank');
$none = array('', '');
$us = array($venue, 'The Copper Lantern');

$about_trio = 'An evening of standards and original tunes from a three piece band led by pianist Rosa Vale, with a guest saxophone for the second set.';
$about_market = 'Shop more than thirty local makers selling ceramics, prints, candles and baked goods while the taps are pouring all afternoon.';
$house = 'Food trucks out front, sixteen taps inside, dogs welcome on the patio and the kitchen is open late every single night of the week.';
$p = function ($owner, $name, $start, array $more = array()) {
  return array($owner, $name, $start, $more);
};

return array(
  // The same event, listed twice.
  array('Copied listing', 'same', $p($us, 'The Blue Trio Live', '19:00', array('desc' => $about_trio)), $p($trio, 'Blue Trio at The Copper Lantern', '19:00', array('desc' => $about_trio))),
  array('Different names, same ticket link and text', 'same', $p($us, 'Jazz Night with Rosa Vale', '19:00', array('desc' => $about_trio, 'ticket' => 'https://tix.test/e/8812')), $p($trio, 'Blue Trio: Rosa Vale & friends', '19:00', array('desc' => $about_trio, 'ticket' => 'https://tix.test/e/8812?utm_source=fb'))),
  array('Names alike, same picture', 'same', $p($us, 'Blue Trio album release', '20:00', array('cover' => 'https://cdn.test/a/991_n.jpg?x=1')), $p($trio, 'Album Release: Blue Trio', '20:00', array('cover' => 'https://cdn2.test/b/991_n.jpg?x=2'))),
  array('Venue names the partner host', 'same', $p($us, 'Trivia Night', '19:00', array('desc' => 'Weekly trivia run by Quiz Kings. Teams of up to six, prizes for the top three tables.')), $p($quiz, 'Trivia at The Copper Lantern', '19:00')),
  array('Starts 30 minutes apart (doors and show)', 'same', $p($us, 'Comedy Showcase ft. Dana Pratt', '19:30', array('ticket' => 'https://tix.test/e/300')), $p($comedy, 'Dana Pratt Comedy Showcase', '20:00', array('ticket' => 'https://tix.test/e/300'))),
  array('Names share nothing but all else matches', 'same', $p($us, 'Saturday Makers Fair', '12:00', array('desc' => $about_market, 'cover' => 'https://cdn.test/77.jpg')), $p($makers, 'Northside Pop-up Market', '12:00', array('desc' => $about_market, 'cover' => 'https://cdn.test/77.jpg'))),
  array('Charity night, reworded', 'same', $p($us, 'Soup Supper Fundraiser', '17:00', array('desc' => 'Raising money for the Harbor Food Bank with bowls of soup, bread and a silent auction.')), $p($soup, 'Harbor Food Bank Soup Supper', '17:00', array('desc' => 'Our yearly soup supper and silent auction. Every bowl helps stock the pantry shelves.'))),
  array('Swing dance, one adds the date', 'same', $p($us, 'Swing Dance Social', '18:30'), $p($dance, 'Swing Dance Social - Friday 5th', '18:30', array('desc' => 'A beginner lesson first, then open floor.'))),
  array('Same event, very different names, same picture only', 'same', $p($us, 'Friday Tunes', '20:00', array('cover' => 'https://cdn.test/55.jpg')), $p($trio, 'Rosa Vale Residency', '20:00', array('cover' => 'https://cdn.test/55.jpg'))),
  array('Same event, unknown owners, copied', 'same', $p($none, 'Blue Trio Live', '19:00', array('desc' => $about_trio)), $p($none, 'The Blue Trio LIVE!', '19:00', array('desc' => $about_trio))),
  array('Same event, partner starts 45 minutes earlier', 'same', $p($us, 'Dana Pratt Comedy Showcase', '20:00'), $p($comedy, 'Dana Pratt Comedy Showcase', '19:15')),

  // Two real events.
  array('Live music and trivia at the same time', 'different', $p($us, 'The Blue Trio Live', '19:00', array('desc' => $about_trio)), $p($quiz, 'Pub Trivia', '19:00', array('desc' => 'Six rounds, teams of six, prizes for the winners.'))),
  array('Trivia and music, both with the house blurb', 'different', $p($us, 'Trivia Night', '19:00', array('desc' => $house)), $p($trio, 'Blue Trio on the Patio', '19:00', array('desc' => $house))),
  array('Same ticket page for the whole venue', 'different', $p($us, 'Trivia Night', '19:00', array('ticket' => 'https://copperlantern.test/tickets', 'desc' => $house)), $p($comedy, 'Open Mic Comedy', '19:00', array('ticket' => 'https://copperlantern.test/tickets', 'desc' => $house))),
  array('Shared organiser ticket page and house blurb', 'different', $p($us, 'Vinyl Listening Party', '18:00', array('ticket' => 'https://tix.test/o/lantern-991', 'desc' => $house)), $p($makers, 'Candle Making Workshop', '18:00', array('ticket' => 'https://tix.test/o/lantern-991', 'desc' => $house))),
  array('Overlapping but different', 'different', $p($us, 'Makers Market', '12:00', array('end' => '18:00', 'desc' => $about_market)), $p($dance, 'Line Dancing Lesson', '15:00', array('end' => '16:00'))),
  array('Market and food drive overlapping', 'different', $p($makers, 'Holiday Makers Market', '12:00', array('end' => '18:00')), $p($soup, 'Holiday Food Drive', '14:00', array('end' => '20:00'))),
  array('Same title, different dates', 'different', $p($us, 'Trivia Night', '19:00'), $p($quiz, 'Trivia Night', '19:00', array('days' => 7))),
  array('Same owner, same title and time (two rooms)', 'different', $p($us, 'Trivia Night', '19:00', array('desc' => $house)), $p($us, 'Trivia Night', '19:00', array('desc' => $house))),
  array('Partner runs two things at once', 'different', $p($quiz, 'Music Trivia', '19:00'), $p($quiz, 'Movie Trivia', '19:00')),
  array('Kids and adults sessions', 'different', $p($us, 'Kids Craft Workshop', '14:00', array('desc' => $about_market)), $p($makers, 'Adults Craft Workshop', '14:00', array('desc' => $about_market))),
  array('Round 1 and Round 2', 'different', $p($us, 'Darts Tournament Round 1', '18:00', array('cover' => 'https://cdn.test/darts.jpg')), $p($quiz, 'Darts Tournament Round 2', '18:00', array('cover' => 'https://cdn.test/darts.jpg'))),
  array('Early and late comedy shows', 'different', $p($us, 'Dana Pratt Early Show', '18:00'), $p($comedy, 'Dana Pratt Late Show', '21:00')),
  array('Two open mics: music and comedy', 'different', $p($us, 'Open Mic', '19:00', array('desc' => 'Bring a guitar and sign up at the door for two songs on the main stage.')), $p($comedy, 'Comedy Open Mic', '19:00', array('desc' => 'Five minute spots for new and working comics upstairs.'))),
  array('Two bands with the same genre words', 'different', $p($us, 'Bluegrass Jam', '18:00'), $p($trio, 'Bluegrass Brunch Band Reunion', '18:00')),
  array('Unknown owners, only the time matches', 'different', $p($none, 'Karaoke', '21:00'), $p($none, 'DJ Marlow', '21:00')),
  array('Unknown owners, same generic name', 'different', $p($none, 'Live Music', '19:00'), $p($none, 'Live Music', '19:00')),
  array('Unknown owner against hosted, shared blurb', 'different', $p($us, 'Cribbage League', '19:00', array('desc' => $house)), $p($none, 'Board Game Meetup', '19:00', array('desc' => $house))),
  array('Lunch and dinner tastings', 'different', $p($us, 'Cider Tasting', '12:00'), $p($makers, 'Cider Tasting', '18:00')),
  array('Different picture and ticket, similar names', 'different', $p($us, 'Winter Comedy Night', '19:00', array('ticket' => 'https://tix.test/e/1', 'cover' => 'https://cdn.test/1.jpg')), $p($comedy, 'Winter Comedy Gala', '19:00', array('ticket' => 'https://tix.test/e/2', 'cover' => 'https://cdn.test/2.jpg'))),
  array('Watch party and the band it clashes with', 'different', $p($us, 'Cup Final Watch Party', '19:00'), $p($trio, 'Blue Trio Live', '19:30')),
  array('Fundraiser and unrelated class', 'different', $p($soup, 'Soup Supper', '17:00'), $p($dance, 'Intro to Salsa', '17:00')),
);
