<?php

namespace Drupal\amfi_import\Commands;

use Drush\Commands\DrushCommands;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Drush command to import AMFI mutual fund schemes and fund houses.
 */
class AmfiImportCommands extends DrushCommands {

  protected $database;
  protected $loggerChannelFactory;

  public function __construct(Connection $database, LoggerChannelFactoryInterface $logger) {
    $this->database = $database;
    $this->loggerChannelFactory = $logger;
  }

  /**
   * Fetches and imports mutual fund schemes & fund houses from AMFI.
   *
   * @command amfi:import
   * @aliases amfi-import
   * @usage drush amfi:import
   */
  public function importSchemes() {
    $url = 'https://www.amfiindia.com/spages/NAVAll.txt';
    $data = @file_get_contents($url);

    if (!$data) {
      $this->logger->error('Failed to fetch data from AMFI.');
      return;
    }

    $lines = explode("\n", $data);
    $schemes = [];
    $fund_houses = [];
    $current_fund_house = '';

    foreach ($lines as $line) {
      $parts = explode(';', $line);

      if (count($parts) === 1 && trim($line) !== '') {
        // This is a fund house row
        $current_fund_house = trim($line);
        $fund_houses[$current_fund_house] = ['fund_house' => $current_fund_house];
      }
      elseif (count($parts) > 5 && is_numeric($parts[0])) {
        // Extract date and convert it to timestamp
        $date_string = trim($parts[5]); // Example: "07-Mar-2025"
        $timestamp = $this->convertDateToTimestamp($date_string);

        // Prepare scheme data
        $schemes[] = [
          'scheme_code' => (int) $parts[0],
          'scheme_name' => trim($parts[3]), // Extracting from 4th position (Index 3)
          'fund_house' => $current_fund_house,
          /*'nav' => is_numeric($parts[4]) ? (float) $parts[4] : NULL,*/
          'updated' => $timestamp,
        ];
      }
    }

    if (empty($schemes)) {
      $this->logger->warning('No valid scheme data found.');
      return;
    }

    $this->batchInsert('amfi_fund_houses', array_values($fund_houses), ['fund_house']);
    $this->batchInsert('amfi_schemes', $schemes, ['scheme_code', 'scheme_name', 'fund_house', 'updated']);

    $this->logger->success('Imported ' . count($fund_houses) . ' fund houses and ' . count($schemes) . ' schemes.');
  }



  /**
   * Efficient batch insert with ON DUPLICATE KEY UPDATE.
   */
  protected function batchInsert($table, array $data, array $fields) {
    if (empty($data)) return;

    $connection = $this->database;
    $transaction = $connection->startTransaction();

    try {
      foreach (array_chunk($data, 500) as $batch) {
        $insert = $connection->insert($table)
          ->fields($fields);

        foreach ($batch as $row) {
          $insert->values($row);
        }

        // Perform standard insert for fund houses
        if ($table === 'amfi_fund_houses') {
          $insert->execute();
        }
        // Handle ON DUPLICATE KEY UPDATE for schemes
        else {
          $update_fields = [];
          foreach ($fields as $field) {
            if ($field !== 'scheme_code') { // Exclude primary key from update
              $update_fields[] = "$field = VALUES($field)";
            }
          }

          if (!empty($update_fields)) {
            $update_sql = "INSERT INTO $table (" . implode(',', $fields) . ") VALUES ";
            $values = [];
            $placeholders = [];

            foreach ($batch as $row) {
              $placeholders[] = '(' . implode(',', array_fill(0, count($row), '?')) . ')';
              $values = array_merge($values, array_values($row));
            }

            $update_sql .= implode(',', $placeholders);
            $update_sql .= " ON DUPLICATE KEY UPDATE " . implode(', ', $update_fields);

            $connection->query($update_sql, $values);
          }
        }
      }
    }
    catch (\Exception $e) {
      // **Rollback is automatic, just log and throw error**
      $this->logger()->error('Database insert failed: ' . $e->getMessage());
      throw new \Exception('Database transaction failed: ' . $e->getMessage());
    }
  }

  /**
   * Convert date string to UNIX timestamp.
   */
  protected function convertDateToTimestamp($date_string) {
    if (!$date_string) {
      return time(); // Default to current timestamp if empty
    }

    $timestamp = strtotime($date_string);
    if ($timestamp === false) {
      $this->logger->warning("Invalid date format: $date_string");
      return time(); // Fallback to current timestamp
    }

    return $timestamp;
  }

}
