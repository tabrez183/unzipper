<?php
/**
 * The Unzipper extracts .zip or .rar archives and .gz files on webservers.
 * It's handy if you do not have shell access. E.g. if you want to upload a lot
 * of files (php framework or image collection) as an archive to save time.
 * As of version 0.1.0 it also supports creating archives.
 *
 * @author  Andreas Tasch, at[tec], attec.at
 * @license GNU GPL v3
 * @package attec.toolbox
 * @version 0.1.1
 */
define('VERSION', '0.1.1');

$timestart = microtime(TRUE);
$GLOBALS['status'] = array();

$unzipper = new Unzipper;
if (isset($_POST['dounzip'])) {
  // Check if an archive was selected for unzipping.
  $archive = isset($_POST['zipfile']) ? strip_tags($_POST['zipfile']) : '';
  $destination = isset($_POST['extpath']) ? strip_tags($_POST['extpath']) : '';
  $unzipper->prepareExtraction($archive, $destination);
}

if (isset($_POST['dozip'])) {
  $zippath = !empty($_POST['zippath']) ? strip_tags($_POST['zippath']) : '.';
  // Resulting zipfile e.g. zipper--2016-07-23--11-55.zip.
  $zipfile = 'zipper-' . date("Y-m-d--H-i") . '.zip';
  Zipper::zipDir($zippath, $zipfile);
}

$timeend = microtime(TRUE);
$time = round($timeend - $timestart, 4);

/**
 * Class Unzipper
 */
class Unzipper {
  public $localdir = '.';
  public $zipfiles = array();

  public function __construct() {
    // Read directory and pick .zip, .rar and .gz files.
    if ($dh = opendir($this->localdir)) {
      while (($file = readdir($dh)) !== FALSE) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'zip'
          || pathinfo($file, PATHINFO_EXTENSION) === 'gz'
          || pathinfo($file, PATHINFO_EXTENSION) === 'rar'
        ) {
          $this->zipfiles[] = $file;
        }
      }
      closedir($dh);

      if (!empty($this->zipfiles)) {
        $GLOBALS['status'] = array('info' => '.zip or .gz or .rar files found, ready for extraction');
      }
      else {
        $GLOBALS['status'] = array('info' => 'No .zip or .gz or rar files found. So only zipping functionality available.');
      }
    }
  }

  /**
   * Prepare and check zipfile for extraction.
   *
   * @param string $archive
   *   The archive name including file extension. E.g. my_archive.zip.
   * @param string $destination
   *   The relative destination path where to extract files.
   */
  public function prepareExtraction($archive, $destination = '') {
    // Determine paths.
    if (empty($destination)) {
      $extpath = $this->localdir;
    }
    else {
      $extpath = $this->localdir . '/' . $destination;
      // Todo: move this to extraction function.
      if (!is_dir($extpath)) {
        mkdir($extpath);
      }
    }
    // Only local existing archives are allowed to be extracted.
    if (in_array($archive, $this->zipfiles)) {
      self::extract($archive, $extpath);
    }
  }

  /**
   * Checks file extension and calls suitable extractor functions.
   *
   * @param string $archive
   *   The archive name including file extension. E.g. my_archive.zip.
   * @param string $destination
   *   The relative destination path where to extract files.
   */
  public static function extract($archive, $destination) {
    $ext = pathinfo($archive, PATHINFO_EXTENSION);
    switch ($ext) {
      case 'zip':
        self::extractZipArchive($archive, $destination);
        break;
      case 'gz':
        self::extractGzipFile($archive, $destination);
        break;
      case 'rar':
        self::extractRarArchive($archive, $destination);
        break;
    }

  }

  /**
   * Decompress/extract a zip archive using ZipArchive.
   *
   * @param $archive
   * @param $destination
   */
  public static function extractZipArchive($archive, $destination) {
    // Check if webserver supports unzipping.
    if (!class_exists('ZipArchive')) {
      $GLOBALS['status'] = array('error' => 'Error: Your PHP version does not support unzip functionality.');
      return;
    }

    $zip = new ZipArchive;

    // Check if archive is readable.
    if ($zip->open($archive) === TRUE) {
      // Check if destination is writable
      if (is_writeable($destination . '/')) {
        $zip->extractTo($destination);
        $zip->close();
        $GLOBALS['status'] = array('success' => 'Files unzipped successfully');
      }
      else {
        $GLOBALS['status'] = array('error' => 'Error: Directory not writeable by webserver.');
      }
    }
    else {
      $GLOBALS['status'] = array('error' => 'Error: Cannot read .zip archive.');
    }
  }

  /**
   * Decompress a .gz File.
   *
   * @param string $archive
   *   The archive name including file extension. E.g. my_archive.zip.
   * @param string $destination
   *   The relative destination path where to extract files.
   */
  public static function extractGzipFile($archive, $destination) {
    // Check if zlib is enabled
    if (!function_exists('gzopen')) {
      $GLOBALS['status'] = array('error' => 'Error: Your PHP has no zlib support enabled.');
      return;
    }

    $filename = pathinfo($archive, PATHINFO_FILENAME);
    $gzipped = gzopen($archive, "rb");
    $file = fopen($destination . '/' . $filename, "w");

    while ($string = gzread($gzipped, 4096)) {
      fwrite($file, $string, strlen($string));
    }
    gzclose($gzipped);
    fclose($file);

    // Check if file was extracted.
    if (file_exists($destination . '/' . $filename)) {
      $GLOBALS['status'] = array('success' => 'File unzipped successfully.');

      // If we had a tar.gz file, let's extract that tar file.
      if (pathinfo($destination . '/' . $filename, PATHINFO_EXTENSION) == 'tar') {
        $phar = new PharData($destination . '/' . $filename);
        if ($phar->extractTo($destination)) {
          $GLOBALS['status'] = array('success' => 'Extracted tar.gz archive successfully.');
          // Delete .tar.
          unlink($destination . '/' . $filename);
        }
      }
    }
    else {
      $GLOBALS['status'] = array('error' => 'Error unzipping file.');
    }

  }

  /**
   * Decompress/extract a Rar archive using RarArchive.
   *
   * @param string $archive
   *   The archive name including file extension. E.g. my_archive.zip.
   * @param string $destination
   *   The relative destination path where to extract files.
   */
  public static function extractRarArchive($archive, $destination) {
    // Check if webserver supports unzipping.
    if (!class_exists('RarArchive')) {
      $GLOBALS['status'] = array('error' => 'Error: Your PHP version does not support .rar archive functionality. <a class="info" href="http://php.net/manual/en/rar.installation.php" target="_blank">How to install RarArchive</a>');
      return;
    }
    // Check if archive is readable.
    if ($rar = RarArchive::open($archive)) {
      // Check if destination is writable
      if (is_writeable($destination . '/')) {
        $entries = $rar->getEntries();
        foreach ($entries as $entry) {
          $entry->extract($destination);
        }
        $rar->close();
        $GLOBALS['status'] = array('success' => 'Files extracted successfully.');
      }
      else {
        $GLOBALS['status'] = array('error' => 'Error: Directory not writeable by webserver.');
      }
    }
    else {
      $GLOBALS['status'] = array('error' => 'Error: Cannot read .rar archive.');
    }
  }

}

/**
 * Class Zipper
 *
 * Copied and slightly modified from http://at2.php.net/manual/en/class.ziparchive.php#110719
 * @author umbalaconmeogia
 */
class Zipper {
  /**
   * Add files and sub-directories in a folder to zip file.
   *
   * @param string $folder
   *   Path to folder that should be zipped.
   *
   * @param ZipArchive $zipFile
   *   Zipfile where files end up.
   *
   * @param int $exclusiveLength
   *   Number of text to be exclusived from the file path.
   */
  private static function folderToZip($folder, &$zipFile, $exclusiveLength) {
    $handle = opendir($folder);

    while (FALSE !== $f = readdir($handle)) {
      // Check for local/parent path or zipping file itself and skip.
      if ($f != '.' && $f != '..' && $f != basename(__FILE__)) {
        $filePath = "$folder/$f";
        // Remove prefix from file path before add to zip.
        $localPath = substr($filePath, $exclusiveLength);

        if (is_file($filePath)) {
          $zipFile->addFile($filePath, $localPath);
        }
        elseif (is_dir($filePath)) {
          // Add sub-directory.
          $zipFile->addEmptyDir($localPath);
          self::folderToZip($filePath, $zipFile, $exclusiveLength);
        }
      }
    }
    closedir($handle);
  }

  /**
   * Zip a folder (including itself).
   *
   * Usage:
   *   Zipper::zipDir('path/to/sourceDir', 'path/to/out.zip');
   *
   * @param string $sourcePath
   *   Relative path of directory to be zipped.
   *
   * @param string $outZipPath
   *   Relative path of the resulting output zip file.
   */
  public static function zipDir($sourcePath, $outZipPath) {
    $pathInfo = pathinfo($sourcePath);
    $parentPath = $pathInfo['dirname'];
    $dirName = $pathInfo['basename'];

    $z = new ZipArchive();
    $z->open($outZipPath, ZipArchive::CREATE);
    $z->addEmptyDir($dirName);
    if ($sourcePath == $dirName) {
      self::folderToZip($sourcePath, $z, 0);
    }
    else {
      self::folderToZip($sourcePath, $z, strlen("$parentPath/"));
    }
    $z->close();

    $GLOBALS['status'] = array('success' => 'Successfully created archive ' . $outZipPath);
  }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <title>Zynex Apparel | Wholesale Shirt Catalogue</title>
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <style type="text/css">
    :root {
      color-scheme: light;
      --base: #ffffff;
      --ink: #0f1a24;
      --muted: #5f6b76;
      --accent: #1d2b3a;
      --accent-light: #f3f5f7;
      --border: #e5e8ec;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      font-family: "Helvetica Neue", Arial, sans-serif;
      color: var(--ink);
      background: var(--base);
      line-height: 1.6;
    }

    img {
      max-width: 100%;
      display: block;
      border-radius: 12px;
    }

    a {
      color: inherit;
      text-decoration: none;
    }

    .container {
      width: min(1140px, 90%);
      margin: 0 auto;
      padding: 0 0 80px;
    }

    header {
      padding: 32px 0;
      border-bottom: 1px solid var(--border);
    }

    .brand {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 24px;
    }

    .brand strong {
      font-size: 1.3rem;
      letter-spacing: 0.08em;
    }

    .nav {
      display: flex;
      gap: 24px;
      font-size: 0.95rem;
      color: var(--muted);
    }

    section {
      padding: 70px 0 0;
    }

    .hero {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 48px;
      align-items: center;
    }

    .hero h1 {
      font-size: clamp(2.4rem, 4vw, 3.2rem);
      margin-bottom: 16px;
    }

    .hero p {
      color: var(--muted);
      margin-bottom: 28px;
      font-size: 1.05rem;
    }

    .cta-group {
      display: flex;
      gap: 16px;
      flex-wrap: wrap;
    }

    .button {
      padding: 12px 26px;
      border-radius: 999px;
      border: 1px solid var(--accent);
      font-weight: 600;
      font-size: 0.95rem;
      transition: transform 0.3s ease, background 0.3s ease;
    }

    .button.primary {
      background: var(--accent);
      color: #fff;
    }

    .button.secondary {
      background: transparent;
      color: var(--accent);
    }

    .button:hover {
      transform: translateY(-2px);
    }

    .section-title {
      font-size: 1.8rem;
      margin-bottom: 10px;
    }

    .section-subtitle {
      color: var(--muted);
      max-width: 700px;
      margin-bottom: 32px;
    }

    .grid {
      display: grid;
      gap: 24px;
    }

    .grid.three {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .grid.four {
      grid-template-columns: repeat(4, minmax(0, 1fr));
    }

    .grid.five {
      grid-template-columns: repeat(5, minmax(0, 1fr));
    }

    .card {
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 24px;
      background: #fff;
      box-shadow: 0 10px 30px rgba(15, 26, 36, 0.05);
      transition: transform 0.3s ease;
    }

    .card:hover {
      transform: translateY(-4px);
    }

    .card h3 {
      margin: 12px 0 8px;
    }

    .muted {
      color: var(--muted);
    }

    .category {
      position: relative;
      overflow: hidden;
      border-radius: 16px;
      border: 1px solid var(--border);
      background: var(--accent-light);
      padding: 24px;
      min-height: 220px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }

    .category span {
      font-weight: 600;
      font-size: 1.1rem;
    }

    .tag {
      display: inline-flex;
      padding: 4px 10px;
      border-radius: 999px;
      background: #fff;
      font-size: 0.75rem;
      color: var(--muted);
      border: 1px solid var(--border);
      width: fit-content;
    }

    .contact {
      background: var(--accent);
      color: #fff;
      border-radius: 20px;
      padding: 36px;
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 24px;
      align-items: center;
    }

    .contact .button {
      border-color: #fff;
    }

    footer {
      padding: 24px 0 40px;
      text-align: center;
      color: var(--muted);
      font-size: 0.9rem;
    }

    @media (max-width: 960px) {
      .hero,
      .contact {
        grid-template-columns: 1fr;
      }

      .grid.three,
      .grid.four,
      .grid.five {
        grid-template-columns: 1fr 1fr;
      }

      .nav {
        display: none;
      }
    }

    @media (max-width: 640px) {
      .grid.three,
      .grid.four,
      .grid.five {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body>
  <header>
    <div class="container brand">
      <strong>ZYNEX APPAREL</strong>
      <nav class="nav">
        <span>Men</span>
        <span>Kids</span>
        <span>Bulk Enquiries</span>
      </nav>
    </div>
  </header>

  <main class="container">
    <section class="hero">
      <div>
        <h1>Wholesale-ready woven shirts for buyers who need style, scale, and trust.</h1>
        <p>Curated men’s and kids’ shirt collections in the mid-premium range, supplied in bulk with consistent sizing and dependable availability.</p>
        <div class="cta-group">
          <a class="button primary" href="#collection">View Collection</a>
          <a class="button secondary" href="#contact">Contact for Bulk Orders</a>
        </div>
      </div>
      <div>
        <img src="https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=900&q=80" alt="Men and kids wearing premium shirts">
      </div>
    </section>

    <section id="about">
      <h2 class="section-title">About Zynex Apparel</h2>
      <p class="section-subtitle">Zynex Apparel is a wholesale seller focused on reliable shirt sourcing for fashion buyers. We bring trend-driven woven styles with consistent quality, making it easy for buyers to select ready collections or match specific requirements.</p>
      <div class="grid three">
        <div class="card">
          <span class="tag">Wholesale Focus</span>
          <h3>Made for bulk buyers</h3>
          <p class="muted">We work only in bulk, supporting retailers and export traders with steady supply and clear communication.</p>
        </div>
        <div class="card">
          <span class="tag">Fashion-Led</span>
          <h3>Trend-aware assortments</h3>
          <p class="muted">Season-ready palettes, fits, and prints that align with market demand.</p>
        </div>
        <div class="card">
          <span class="tag">Consistency</span>
          <h3>Reliable repeat orders</h3>
          <p class="muted">We prioritize uniform sizing, dependable finishing, and stable quality across batches.</p>
        </div>
      </div>
    </section>

    <section id="collection">
      <h2 class="section-title">What We Offer</h2>
      <p class="section-subtitle">Wholesale-ready shirt collections designed for consistent bulk supply across men’s and kids’ categories.</p>
      <div class="grid three">
        <div class="card">
          <img src="https://images.unsplash.com/photo-1521572267360-ee0c2909d518?auto=format&fit=crop&w=800&q=80" alt="Men's woven shirts">
          <h3>Men’s Woven Shirts</h3>
          <p class="muted">Formal and casual collections with clean patterns, classic fits, and market-ready colors.</p>
        </div>
        <div class="card">
          <img src="https://images.unsplash.com/photo-1524504388940-b1c1722653e1?auto=format&fit=crop&w=800&q=80" alt="Kids' woven shirts">
          <h3>Kids’ Woven Shirts</h3>
          <p class="muted">Comfort-driven woven shirts in coordinated prints and everyday-ready palettes.</p>
        </div>
        <div class="card">
          <img src="https://images.unsplash.com/photo-1503342217505-b0a15ec3261c?auto=format&fit=crop&w=800&q=80" alt="Wholesale ready styles">
          <h3>Ready Styles</h3>
          <p class="muted">Quick selection of bulk-friendly styles with consistent sizing and minimum reorder friction.</p>
        </div>
      </div>
    </section>

    <section id="why">
      <h2 class="section-title">Why Choose Zynex Apparel</h2>
      <p class="section-subtitle">A wholesale partner focused on quality, clarity, and long-term business.</p>
      <div class="grid four">
        <div class="card">
          <h3>Trend-relevant collections</h3>
          <p class="muted">Up-to-date silhouettes and print stories that help you sell with confidence.</p>
        </div>
        <div class="card">
          <h3>Reliable bulk availability</h3>
          <p class="muted">Planned assortments ready for larger orders and steady repeat demand.</p>
        </div>
        <div class="card">
          <h3>Clean finishing standards</h3>
          <p class="muted">Sharp collars, clean stitching, and a polished hand-feel.</p>
        </div>
        <div class="card">
          <h3>Transparent communication</h3>
          <p class="muted">Clear timelines, requirements, and updates throughout the order cycle.</p>
        </div>
      </div>
    </section>

    <section id="categories">
      <h2 class="section-title">Product Categories</h2>
      <p class="section-subtitle">Browse the core segments that buyers use for quick reference and bulk selection.</p>
      <div class="grid three">
        <div class="category">
          <span>Men’s Formal Shirts</span>
          <p class="muted">Structured fits, classic colors, and polished details.</p>
          <span class="tag">View styles →</span>
        </div>
        <div class="category">
          <span>Men’s Casual / Printed Shirts</span>
          <p class="muted">Everyday prints, relaxed fits, and trend-led palettes.</p>
          <span class="tag">View styles →</span>
        </div>
        <div class="category">
          <span>Kids’ Shirts</span>
          <p class="muted">Comfort-first fabrics with coordinated prints.</p>
          <span class="tag">View styles →</span>
        </div>
      </div>
    </section>

    <section id="quality">
      <h2 class="section-title">Quality &amp; Trust</h2>
      <p class="section-subtitle">Focused on consistent quality and dependable wholesale supply.</p>
      <div class="grid three">
        <div class="card">
          <h3>Fabric selection standards</h3>
          <p class="muted">Hand-feel, GSM checks, and colorfastness aligned with mid-premium expectations.</p>
        </div>
        <div class="card">
          <h3>Size consistency</h3>
          <p class="muted">Clear size specs for men and kids, maintained across bulk orders.</p>
        </div>
        <div class="card">
          <h3>Finishing &amp; packing care</h3>
          <p class="muted">Neat stitching, collar checks, and clean folding for bulk dispatch.</p>
        </div>
      </div>
    </section>

    <section id="process">
      <h2 class="section-title">Our Product Development Process</h2>
      <p class="section-subtitle">From selection to dispatch — a streamlined wholesale process.</p>
      <div class="grid five">
        <div class="card">
          <h3>Fabric Selection</h3>
          <p class="muted">Curated fabrics matched to the intended category and price band.</p>
        </div>
        <div class="card">
          <h3>Design &amp; Style Curation</h3>
          <p class="muted">Market-led colors, prints, and fits selected for bulk-ready ranges.</p>
        </div>
        <div class="card">
          <h3>Stitching &amp; Finishing</h3>
          <p class="muted">Clean finishing checks to ensure a polished wholesale presentation.</p>
        </div>
        <div class="card">
          <h3>Quality Check</h3>
          <p class="muted">Inspection for sizing accuracy, stitching neatness, and overall appearance.</p>
        </div>
        <div class="card">
          <h3>Packing &amp; Dispatch</h3>
          <p class="muted">Order-wise packing for easier distribution and warehouse handling.</p>
        </div>
      </div>
    </section>

    <section id="contact">
      <div class="contact">
        <div>
          <h2>Contact / How to Work With Us</h2>
          <p class="muted">For bulk enquiries, style details, and pricing — connect directly with our team.</p>
          <p class="muted">WhatsApp: +91 98765 43210<br>Phone: +91 98765 43210<br>Email: sales@zynexapparel.com<br>Location: Tiruppur, Tamil Nadu</p>
        </div>
        <div class="cta-group">
          <a class="button primary" href="https://wa.me/919876543210">WhatsApp for Bulk Orders</a>
          <a class="button secondary" href="tel:+919876543210">Call Sales Team</a>
        </div>
      </div>
    </section>
  </main>

  <footer>
    <div class="container">
      <p>Mid-premium wholesale shirts for men and kids. Catalogue-first, conversation-second.</p>
    </div>
  </footer>
</body>
</html>
