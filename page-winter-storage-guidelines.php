<?php
/**
 * Template Name: Winter Storage Guidelines
 * Members-only winter wet storage guide ("Wintering Afloat"). Renders for a Page
 * with slug "winter-storage-guidelines", or at /winter-storage-guidelines/ with no Page (fallback in
 * inc/winter-storage.php). Linked from Member Documents on the Members Area.
 *
 * @package Orienta_Yacht_Club
 */

// Members only: send guests to login, returning here afterward.
if ( ! is_user_logged_in() ) {
	wp_redirect( add_query_arg( 'oyc_members_only', '1', wp_login_url( oyc_ws_url() ) ) );
	exit;
}
// Signed in but not yet approved by an officer: same stop as other members-only pages.
if ( function_exists( 'oyc_user_may_view_members_content' ) && ! oyc_user_may_view_members_content() ) {
	wp_die(
		'<h1>' . esc_html__( 'Your login is awaiting approval', 'orienta-yacht-club' ) . '</h1>'
		. '<p>' . esc_html__( 'Thanks for signing up. A club officer still needs to confirm your membership before the members’ area opens up. You will get an email as soon as that is done.', 'orienta-yacht-club' ) . '</p>'
		. '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Return to the Orienta Yacht Club home page', 'orienta-yacht-club' ) . '</a></p>',
		esc_html__( 'Awaiting approval', 'orienta-yacht-club' ),
		array( 'response' => 403 )
	);
}

get_header();

// Diagrams carry no-lazyload/skip-lazy so Smush leaves them alone (its lazy-load
// swap left them blank on staging); the browser's own loading="lazy" still applies.
$toc = array(
	'why'      => 'Why it’s different',
	'plan'     => 'The plan',
	'lines'    => 'Dock lines',
	'hitch'    => 'Cleat hitch',
	'snug'     => 'Snug lines',
	'chafe'    => 'Chafe gear',
	'fenders'  => 'Fenders',
	'covers'   => 'Covers',
	'systems'  => 'Water & power',
	'visits'   => 'Visits & snow',
	'storm'    => 'Storm routine',
	'safety'   => 'Safety',
	'problem'  => 'Someone else’s boat',
	'contacts' => 'Contacts',
);
?>

<div class="page-hero">
	<div class="container">
		<p class="page-hero-eyebrow"><?php esc_html_e( 'Members only', 'orienta-yacht-club' ); ?></p>
		<h1 class="page-hero-title"><?php esc_html_e( 'Winter Storage Guidelines', 'orienta-yacht-club' ); ?></h1>
		<p class="page-hero-sub"><?php esc_html_e( 'Wintering afloat: keeping your boat safe in the water through a Long Island Sound winter.', 'orienta-yacht-club' ); ?></p>
	</div>
</div>

<section class="section">
	<div class="container page-content ws-page" id="winter">

		<p class="ws-photos-link"><a href="<?php echo esc_url( function_exists( 'oyc_wsp_url' ) ? oyc_wsp_url() : home_url( '/winter-storage-photos/' ) ); ?>"><?php esc_html_e( 'See it in photos', 'orienta-yacht-club' ); ?> <span aria-hidden="true">&rarr;</span></a> <span class="ws-photos-link__sub"><?php esc_html_e( 'Snow, ice and the deicers at work, from past winters at the club.', 'orienta-yacht-club' ); ?></span></p>

		<nav class="ws-toc" aria-label="<?php esc_attr_e( 'On this page', 'orienta-yacht-club' ); ?>">
			<?php foreach ( $toc as $id => $label ) : ?>
				<a href="#ws-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>

		<!-- Why -->
		<section class="ws-block" id="ws-why">
			<h2>Why winter in the water is different</h2>
			<div class="ws-grid ws-grid--4">
				<div class="ws-card"><h3>Wind</h3><p>Nor’easters and winter gales can blow hard for a day or more, often from directions our docks rarely see in summer.</p></div>
				<div class="ws-card"><h3>Storm surge</h3><p>A strong easterly piles water into the western Sound. Our floating docks ride it up, but more of each boat is exposed to wind and waves.</p></div>
				<div class="ws-card"><h3>Ice and snow</h3><p>Snow loads covers and decks. Ice makes docks slick and lines stiff, and freezing can crack fittings.</p></div>
				<div class="ws-card"><h3>Fewer eyes</h3><p>The club is quiet in winter. A loose line or a flooding bilge can go unnoticed for days unless we plan checks.</p></div>
			</div>
			<p class="ws-goal"><strong>The goal:</strong> a boat that can look after itself through a week of bad weather.</p>
		</section>

		<!-- Plan -->
		<section class="ws-block" id="ws-plan">
			<h2>The winter plan at a glance</h2>
			<ol class="ws-steps">
				<li><span class="ws-steps__n">1</span><h3>Before you leave</h3><p>Lines, chafe gear, fenders, cover, systems and paperwork done 2 weeks after winter commissioning.</p></li>
				<li><span class="ws-steps__n">2</span><h3>Through the winter</h3><p>Visit every two weeks* and after every storm or heavy snow. Clear snow.</p><p class="ws-note">*You may delegate another member.</p></li>
				<li class="is-storm"><span class="ws-steps__n">3</span><h3>When a storm is forecast</h3><p>The Winter Dock Master emails owners. Volunteers agree who checks when.</p></li>
				<li><span class="ws-steps__n">4</span><h3>After the storm</h3><p>First safe visit after the peak tide. The Winter Dock Master will email an all clear.</p><p>If problems are found, the responsible owner(s) will be notified to correct them.</p></li>
			</ol>
		</section>

		<!-- Dock lines -->
		<section class="ws-block" id="ws-lines">
			<h2>Double up your dock lines</h2>
			<div class="ws-split">
				<div class="ws-text">
					<h3 class="ws-label">What it is</h3>
					<p>A dock section with three cleats along the edge, and one pole (if available) you can also use.</p>
					<h3 class="ws-label">Why it matters here</h3>
					<p>With only three cleats, every line must count. The pole can give you one more secure point, so you can still double up and keep a second line holding the boat. Winter loads are far higher than summer ones. If one line chafes through or a cleat lets go, the second line is still holding the boat.</p>
					<h3 class="ws-label">What good looks like</h3>
					<ul class="ws-checks">
						<li>Bow and stern lines, two of each</li>
						<li>Fore and aft springs, which stop the boat surging forward or back</li>
						<li>Lines sized for a winter gale, not a summer weekend</li>
						<li>Each line on its own cleat where you can, set snug</li>
						<li>Avoid doubling up on a neighbor’s cleat</li>
						<li>Replace any line that is stiff, faded or already chafed</li>
						<li>Spread the lines across all three cleats, not stacked on one</li>
						<li>Use the pole (if available) as an extra anchor point for a spring or second line</li>
						<li>Check that cleats and pole are solid before the weather turns</li>
					</ul>
				</div>
				<div class="ws-figs">
					<figure class="ws-fig">
						<figcaption class="ws-fig__title">With a pole</figcaption>
						<img src="<?php echo esc_url( oyc_ws_img( 'dock-lines-pole.jpg' ) ); ?>" width="1200" height="313" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Boat alongside the dock with a pole: one bow line to the pole, one to the bow cleat, stern lines to the stern cleat, and springs to the bow and stern cleats.">
					</figure>
					<figure class="ws-fig">
						<figcaption class="ws-fig__title">No pole: both bow lines on one cleat or another available cleat</figcaption>
						<img src="<?php echo esc_url( oyc_ws_img( 'dock-lines-no-pole.jpg' ) ); ?>" width="1200" height="313" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Boat alongside the dock with no pole: both bow lines share the bow cleat, stern lines to the stern cleat, and springs to the bow and stern cleats.">
					</figure>
					<p class="ws-legend"><span class="ws-legend__item"><span class="ws-swatch ws-swatch--orange"></span> Bow and stern lines, two of each</span><span class="ws-legend__item"><span class="ws-swatch ws-swatch--blue"></span> Fore and aft springs</span></p>
					<p class="ws-caption">Springs run to the bow and stern cleats. With a pole, one bow line goes to the pole and one to a dock cleat; without one, both bow lines share the bow dock cleat. If other cleats are available, an ideal setup would be one line per cleat.</p>
				</div>
			</div>
		</section>

		<!-- Cleat hitch -->
		<section class="ws-block" id="ws-hitch">
			<h2>Tie off with a proper cleat hitch</h2>
			<ol class="ws-hitch">
				<li>
					<img src="<?php echo esc_url( oyc_ws_img( 'cleat-1-turn.jpg' ) ); ?>" width="350" height="206" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Line taking a full turn around the base of a cleat.">
					<h3><span class="ws-steps__n">1</span>Take a full turn</h3>
					<p>Lead the line to the far horn and take one full turn around the base, under both horns.</p>
				</li>
				<li>
					<img src="<?php echo esc_url( oyc_ws_img( 'cleat-2-figure-eight.jpg' ) ); ?>" width="350" height="206" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Line crossing over the top of the cleat in a figure eight.">
					<h3><span class="ws-steps__n">2</span>Make a figure eight</h3>
					<p>Cross over the top, pass under the opposite horn, then cross back over the top.</p>
				</li>
				<li>
					<img src="<?php echo esc_url( oyc_ws_img( 'cleat-3-hitch.jpg' ) ); ?>" width="350" height="206" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Finished cleat hitch with the tail pinned under a locking hitch.">
					<h3><span class="ws-steps__n">3</span>Lock it with a hitch</h3>
					<p>Twist an underhand loop, drop it over the horn so the tail is pinned, and pull tight.</p>
				</li>
			</ol>
			<div class="ws-callout"><strong>Don’t pile on extra turns.</strong> They jam under load and make the line slow to release in an emergency. Coil the tail neatly on the dock.</div>
		</section>

		<!-- Snug -->
		<section class="ws-block" id="ws-snug">
			<h2>Keep lines snug: our docks float</h2>
			<div class="ws-split">
				<div class="ws-text">
					<h3 class="ws-label">What it is</h3>
					<p>Our docks rise and fall with the water, and the boat rises with them. Lines don’t need slack for tide or storm surge.</p>
					<h3 class="ws-label">Why it matters here</h3>
					<p>Slack lets the boat run back and forth and build speed before the line catches it. Each jerk shock-loads the cleats, stretches and chafes the line, and can let the hull reach the dock.</p>
					<h3 class="ws-label">What good looks like</h3>
					<ul class="ws-checks">
						<li>Every line snug, with no slack</li>
						<li>Boat held snug to the dock</li>
						<li>Re-snug after the first blow, since new line stretches</li>
					</ul>
				</div>
				<div class="ws-figs">
					<figure class="ws-fig">
						<img src="<?php echo esc_url( oyc_ws_img( 'snug-lines.jpg' ) ); ?>" width="1200" height="672" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Slack line: the boat surges back and forth and jerks the line. Snug line: the boat is held in place under steady load.">
					</figure>
					<p class="ws-caption">Because the dock floats, a snug line stays snug at any water level. Slack only gives the boat room to build up speed.</p>
				</div>
			</div>
		</section>

		<!-- Chafe -->
		<section class="ws-block" id="ws-chafe">
			<h2>Chafe gear: protect lines where they rub</h2>
			<div class="ws-split">
				<div class="ws-text">
					<h3 class="ws-label">What it is</h3>
					<p>A sleeve, such as a length of hose or a purpose-made chafe guard, over the line wherever it crosses a chock, rail, cleat edge or dock edge.</p>
					<h3 class="ws-label">Why it matters here</h3>
					<p>In a gale a line saws back and forth over that edge for hours. Bare line can wear through well before the storm ends, and chafe is one of the most common reasons boats break loose.</p>
					<h3 class="ws-label">What good looks like</h3>
					<ul class="ws-checks">
						<li>Gear on every line, at every point where it touches</li>
						<li>Tied on so it can’t slide away from the rub</li>
						<li>Checked after every storm</li>
					</ul>
				</div>
				<div class="ws-figs">
					<figure class="ws-fig">
						<img src="<?php echo esc_url( oyc_ws_img( 'chafe-gear.jpg' ) ); ?>" width="1200" height="672" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Bare line wears through where it bends over an edge; with chafe gear a sleeve covers the rub and is tied on at both ends.">
					</figure>
					<p class="ws-caption">The line rubs at the edge. A sleeve takes the wear instead, but only if it stays put, so tie it on at both ends.</p>
				</div>
			</div>
		</section>

		<!-- Fenders -->
		<section class="ws-block" id="ws-fenders">
			<h2>Fender positioning</h2>
			<div class="ws-split">
				<div class="ws-text">
					<h3 class="ws-label">What it is</h3>
					<p>Fenders keep the hull off the dock.</p>
					<h3 class="ws-label">Why it matters here</h3>
					<p>On a floating dock the hull meets the dock at the same height whatever the tide. Place the fenders so they stay in continuous contact with the dock.</p>
					<h3 class="ws-label">What good looks like</h3>
					<ul class="ws-checks">
						<li>Enough fenders, set where the hull meets the dock</li>
						<li>Fender lines adjusted to the right height so they can’t ride up or slip below the dock</li>
						<li>Fenders tend to move upwards, so set them about two-thirds of the way down</li>
					</ul>
				</div>
				<div class="ws-figs">
					<figure class="ws-fig">
						<img src="<?php echo esc_url( oyc_ws_img( 'fender-height.jpg' ) ); ?>" width="1200" height="621" loading="lazy" decoding="async" class="no-lazyload skip-lazy" alt="Fender hung too low misses where the hull meets the dock, so the boat rolls and the hull hits the dock edge. Fender at dock-top height sits where the hull meets the dock.">
					</figure>
					<p class="ws-caption">Seen from bow or stern. This positioning gives the fenders a flat surface to bear on, so they stay between the hull and the dock.</p>
				</div>
			</div>
		</section>

		<!-- Covers -->
		<section class="ws-block" id="ws-covers">
			<h2>Covers and windage</h2>
			<div class="ws-split">
				<div class="ws-text">
					<h3 class="ws-label">What it is</h3>
					<p>Windage is everything above the water that the wind can push on: canvas, sails, covers, even halyards.</p>
					<h3 class="ws-label">Why it matters here</h3>
					<p>More windage means more load on every line and cleat. A loose cover flaps, chafes itself and nearby lines, and can tear free and take hardware with it. Neighboring boats feel it too.</p>
				</div>
				<div class="ws-panel">
					<h3 class="ws-label">What good looks like</h3>
					<ul class="ws-checks">
						<li>Cover tight and well lashed, with no loose flaps</li>
						<li>Tie-downs led so they won’t chafe through</li>
						<li>Sails off, including roller-furled headsails</li>
						<li>Dodger, bimini and loose canvas off</li>
						<li>Halyards tied away from the mast</li>
					</ul>
				</div>
			</div>
		</section>

		<!-- Systems -->
		<section class="ws-block" id="ws-systems">
			<h2>Water, power and freezing</h2>
			<div class="ws-grid ws-grid--3">
				<div class="ws-card"><h3>Bilge pump and float switch</h3><p>Test both. This is what keeps a leaking or snow-loaded boat afloat.</p></div>
				<div class="ws-card"><h3>Batteries</h3><p>Charged or on a charger, so the pump can run when needed.</p></div>
				<div class="ws-card"><h3>Drains</h3><p>Cockpit drains and scuppers clear, so rain and snowmelt get out.</p></div>
				<div class="ws-card"><h3>Winterize</h3><p>Engine and water systems as for a hauled boat. Close seacocks you don’t need.</p></div>
				<div class="ws-card"><h3>Shore power</h3><p>Cord in good shape, connections off the dock and out of the water. Follow club rules on heaters and power.</p></div>
				<div class="ws-card ws-card--warn"><h3>Deicers and dock power</h3><p>Leave these to the dock team. Report a problem rather than adjusting it yourself.</p></div>
			</div>
		</section>

		<!-- Visits -->
		<section class="ws-block" id="ws-visits">
			<h2>Through the winter: visits and snow</h2>
			<div class="ws-visits">
				<div class="ws-big">
					<span class="ws-big__pre">Visit every</span>
					<span class="ws-big__num">2 weeks*</span>
					<span class="ws-big__post">and after every storm or heavy snow</span>
					<span class="ws-big__note">*Boat owners may appoint a designee</span>
				</div>
				<div class="ws-stack">
					<div class="ws-card"><h3>Clear the snow</h3><p>Wet snow is heavy. It can collapse a cover, block drains and push a boat low enough to take on water. Clear the deck and cover after a heavy fall.</p></div>
					<div class="ws-card"><h3>Act on reports</h3><p>When the dock team reports a loose or chafed line on your boat, fix it within one week, or arrange for someone to do it for you.</p></div>
				</div>
			</div>
		</section>

		<!-- Storm -->
		<section class="ws-block" id="ws-storm">
			<h2>When a storm is coming: the dock check routine</h2>
			<div class="ws-grid ws-grid--3 ws-phases">
				<div class="ws-card ws-phase ws-phase--before">
					<span class="ws-pill">Before</span>
					<p class="ws-when">When a gale or storm is forecast</p>
					<ul>
						<li>The Winter Dock Master emails all wet storage owners to check lines, chafe gear and fenders.</li>
						<li>Volunteers agree who checks when, work through the OYC Winter Check List, and report to the Winter Dock Master, who contacts individual boat owners when needed.</li>
					</ul>
				</div>
				<div class="ws-card ws-phase ws-phase--during">
					<span class="ws-pill">During</span>
					<p class="ws-when">While it’s blowing</p>
					<ul>
						<li>Stay off the docks when it’s dangerous. Watch the dock cameras instead:
							<a href="https://www.youtube.com/watch?v=ZCZD24TrHS8" target="_blank" rel="noopener">Camera 1</a> ·
							<a href="https://www.youtube.com/watch?v=97UMQSFusyc" target="_blank" rel="noopener">Camera 2</a></li>
						<li>If you do go, follow the <a href="#ws-safety">safety rules below</a>.</li>
					</ul>
				</div>
				<div class="ws-card ws-phase ws-phase--after">
					<span class="ws-pill">After</span>
					<p class="ws-when">First safe visit, ideally after the peak high tide</p>
					<ul>
						<li>Each boat: lines intact, chafe gear in place, fenders where they belong, floating level and clear of the dock, cover secure.</li>
						<li>The dock: deicers running, cords secured, boards and electric lines intact.</li>
						<li>An all clear will be emailed to members. If a problem has been found, the Winter Dock Master will contact the owner of any boat that needs attention.</li>
					</ul>
				</div>
			</div>
		</section>

		<!-- Safety -->
		<section class="ws-block" id="ws-safety">
			<h2>Your own safety comes first</h2>
			<div class="ws-grid ws-grid--4">
				<div class="ws-card"><h3>Stay off when it’s dangerous</h3><p>In high wind, surge or ice, watch the dock cameras instead of going down.</p></div>
				<div class="ws-card"><h3>Bring a buddy</h3><p>Don’t work on the docks alone in winter.</p></div>
				<div class="ws-card"><h3>Wear a life jacket</h3><p>Every time, even for a quick look.</p></div>
				<div class="ws-card"><h3>Crampons on ice</h3><p>Winter docks are slick, and boards can be loose after a storm.</p></div>
			</div>
			<div class="ws-banner"><strong>A fall into winter water causes a hypothermia emergency within minutes.</strong> No boat is worth the risk.</div>
		</section>

		<!-- Someone else's boat -->
		<section class="ws-block" id="ws-problem">
			<h2>Spotting a problem on someone else’s boat</h2>
			<p class="ws-intro">What the checklist asks you to do when something looks wrong on another member’s boat.</p>
			<div class="ws-grid ws-grid--2">
				<div class="ws-card ws-card--urgent">
					<h3>Urgent: boat or dock at risk now</h3>
					<p class="ws-when">A line parting or chafed through, a cover tearing loose in a storm, a fender gone, a boat riding against the dock, a bilge flooding.</p>
					<p><strong>Fix it right away, then tell the owner the same day what you found and did.</strong></p>
				</div>
				<div class="ws-card">
					<h3>Everything else</h3>
					<p class="ws-when">Lines that could be better set, missing chafe gear, a fender at the wrong height.</p>
					<p><strong>Tell the owner first and let them fix it, or agree with them that you will.</strong></p>
				</div>
			</div>
			<div class="ws-callout"><strong>Either way:</strong> don’t board without the owner’s okay unless it’s an emergency, never put yourself at risk, use the owner’s own gear where you can, and note on the wet storage list what was done.</div>
		</section>

		<!-- Contacts -->
		<section class="ws-block" id="ws-contacts">
			<h2>Paperwork, contacts and questions</h2>
			<div class="ws-grid ws-grid--2">
				<div class="ws-card">
					<h3>Before you leave</h3>
					<ul class="ws-checks">
						<li>Give the club your mobile, an emergency contact, and a local person who can come down if needed</li>
						<li>Confirm your insurance covers winter in-water storage</li>
						<li>Sign the club’s winter wet storage agreement</li>
					</ul>
				</div>
				<div class="ws-card">
					<h3>Who to call</h3>
					<ul class="ws-contacts">
						<li><span class="ws-contacts__role">Winter Dock Master</span> Robert Leviton · <a href="tel:+19147158102">914-715-8102</a></li>
						<li><span class="ws-contacts__role">Storm-check volunteers</span> As shared with members</li>
						<li><span class="ws-contacts__role">Emergency or marine assistance</span> <a href="tel:911">911</a> and the Mamaroneck Harbor Master · <a href="tel:+19147777744">914-777-7744</a></li>
					</ul>
				</div>
			</div>
			<p class="ws-foot">Questions? Call the Winter Dock Master.</p>
		</section>

	</div>
</section>

<?php get_footer(); ?>
