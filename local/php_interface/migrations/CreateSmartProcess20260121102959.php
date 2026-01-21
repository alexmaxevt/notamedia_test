<?php

namespace Sprint\Migration;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;

class CreateSmartProcess20260121102959 extends Version
{
    private $entityTypeId;
    private $processCode = 'MY_SMART_PROCESS';
    private $tableName;

    public function up()
    {
        Loader::includeModule('crm');
        $this->out("Начинаем миграцию по созданию смарт-процесса");

        try {
            // Удаляем существующий смарт-процесс, если есть
            $this->cleanupExisting();

            // 1. Создаем смарт-процесс с правильными полями
            $this->createSmartProcess();

            // 2. Создаем таблицу для элементов
            $this->createDynamicTable();

            // 3. Создаем две воронки
            $this->createFunnels();

            // 4. Создаем стадии
            $this->createStages();

            // 5. Создаем пользовательские поля
            $this->createUserFields();

            // 6. Создаем файл роутинга
            $this->createRoutingFile();

            // 7. Инициализируем динамический тип
            $this->initializeDynamicType();

            // 8. Добавляем тестовый элемент для проверки
            $this->addTestItem();

            // 9. Принудительно обновляем кеш системы
            $this->forceCacheUpdate();

            $this->out("Миграция успешно выполнена");

            $this->createSuccessMarker();

            return $this->forceSuccessfulMigration();

        } catch (\Exception $e) {
            $this->out("Ошибка при выполнении миграции: %s", $e->getMessage());
            throw $e;
        }
    }

    // метод нужен, если несколько раз запускать миграцию, чтобы удалилсь остаточные данные, если таковые есть
    private function cleanupExisting()
    {
        $this->out("Очистка существующих данных...");

        $connection = Application::getConnection();

        // Удаляем смарт-процесс
        $type = $connection->query("
            SELECT ENTITY_TYPE_ID 
            FROM b_crm_dynamic_type 
            WHERE CODE = 'MY_SMART_PROCESS'
        ")->fetch();

        if ($type) {
            $entityTypeId = $type['ENTITY_TYPE_ID'];
            $tableName = 'b_crm_dynamic_' . $entityTypeId;

            $this->out("Найден существующий смарт-процесс с EntityTypeId: %s", $entityTypeId);

            // Удаляем пользовательские поля с полной очисткой
            $entityId = 'CRM_' . $entityTypeId . '_DYNAMIC';
            $this->deleteAllUserFieldsForEntity($entityId);

            // Удаляем стадии
            $connection->query("DELETE FROM b_crm_status WHERE ENTITY_ID LIKE 'DYNAMIC_{$entityTypeId}_%'");

            // Удаляем категории
            $connection->query("DELETE FROM b_crm_item_category WHERE ENTITY_TYPE_ID = " . (int)$entityTypeId);

            // Удаляем таблицу
            $tableExists = $connection->query("SHOW TABLES LIKE '{$tableName}'")->fetch();
            if ($tableExists) {
                $connection->query("DROP TABLE IF EXISTS {$tableName}");
            }

            // Удаляем тип
            $connection->query("DELETE FROM b_crm_dynamic_type WHERE ENTITY_TYPE_ID = " . (int)$entityTypeId);

            $this->out("Удален существующий смарт-процесс");
        }

        // проверяем все entity ID для данного смарт-процесса
        $this->deleteAllUserFieldsForEntity('CRM_128_DYNAMIC');
        $this->deleteAllUserFieldsForEntity('CRM_129_DYNAMIC');
        $this->deleteAllUserFieldsForEntity('CRM_130_DYNAMIC');
    }

    private function deleteAllUserFieldsForEntity($entityId)
    {
        $fields = \CUserTypeEntity::GetList([], ['ENTITY_ID' => $entityId]);
        $count = 0;
        while ($field = $fields->Fetch()) {
            $userTypeEntity = new \CUserTypeEntity();
            $result = $userTypeEntity->Delete($field['ID']);
            if ($result) {
                $count++;
            }
        }
        if ($count > 0) {
            $this->out("Удалено полей для сущности %s: %s", $entityId, $count);
        }
    }

    private function createSmartProcess()
    {
        $this->out("Создание смарт-процесса...");

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        // Получаем следующий доступный entityTypeId
        $this->entityTypeId = $this->findFreeEntityId();

        if (!$this->entityTypeId) {
            throw new \Exception('Не удалось найти свободный EntityTypeId в диапазоне 128-192');
        }

        $this->out("Будет использован EntityTypeId: %s", $this->entityTypeId);

        // Генерируем имя таблицы
        $this->tableName = 'b_crm_dynamic_' . $this->entityTypeId;

        // Получаем максимальный ID для сортировки
        $maxIdResult = $connection->query("SELECT MAX(ID) as max_id FROM b_crm_dynamic_type")->fetch();
        $newId = $maxIdResult['max_id'] ? $maxIdResult['max_id'] + 1 : 1;

        // Создаем смарт-процесс с полным набором полей
        $data = [
            'ID' => $newId,
            'ENTITY_TYPE_ID' => $this->entityTypeId,
            'CUSTOM_SECTION_ID' => 0,
            'CODE' => $this->processCode,
            'NAME' => 'Мой Smart Process',
            'TITLE' => 'Элемент Smart-процесса',
            'TABLE_NAME' => $this->tableName,
            'CREATED_BY' => 1,
            'IS_CATEGORIES_ENABLED' => 'Y',
            'IS_STAGES_ENABLED' => 'Y',
            'IS_BEGIN_CLOSE_DATES_ENABLED' => 'Y',
            'IS_CLIENT_ENABLED' => 'Y',
            'IS_LINK_WITH_PRODUCTS_ENABLED' => 'N',
            'IS_CRM_TRACKING_ENABLED' => 'N',
            'IS_MYCOMPANY_ENABLED' => 'N',
            'IS_DOCUMENTS_ENABLED' => 'N',
            'IS_SOURCE_ENABLED' => 'N',
            'IS_USE_IN_USERFIELD_ENABLED' => 'Y',
            'IS_OBSERVERS_ENABLED' => 'Y',
            'IS_RECYCLEBIN_ENABLED' => 'Y',
            'IS_AUTOMATION_ENABLED' => 'Y',
            'IS_BIZ_PROC_ENABLED' => 'N',
            'IS_SET_OPEN_PERMISSIONS' => 'N',
            'IS_PAYMENTS_ENABLED' => 'N',
            'IS_COUNTERS_ENABLED' => 'Y',
            'CREATED_TIME' => date('Y-m-d H:i:s'),
            'UPDATED_TIME' => date('Y-m-d H:i:s'),
            'UPDATED_BY' => 1,
            'IS_INITIALIZED' => 'Y',
        ];

        // Получаем существующие колонки таблицы
        $columns = $connection->query("SHOW COLUMNS FROM b_crm_dynamic_type")->fetchAll();
        $columnNames = array_column($columns, 'Field');

        // Фильтруем данные по существующим колонкам
        $filteredData = [];
        foreach ($data as $field => $value) {
            if (in_array($field, $columnNames)) {
                $filteredData[$field] = $value;
            }
        }

        $fields = [];
        $values = [];

        foreach ($filteredData as $field => $value) {
            $fields[] = $helper->quote($field);
            $values[] = "'" . $helper->forSql($value) . "'";
        }

        $sql = "INSERT INTO b_crm_dynamic_type (" . implode(', ', $fields) . ") 
                VALUES (" . implode(', ', $values) . ")";

        $connection->query($sql);

        $this->out("Смарт-процесс создан. ID: %s, Entity ID: %s", $newId, $this->entityTypeId);
    }

    private function createDynamicTable()
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        $this->out("Создание таблицы для элементов: %s", $this->tableName);

        // Проверяем существование таблицы
        $tableExists = $connection->query("SHOW TABLES LIKE '{$this->tableName}'")->fetch();

        if ($tableExists) {
            $this->out("Таблица %s уже существует, удаляем и создаем заново", $this->tableName);
            $connection->query("DROP TABLE IF EXISTS {$this->tableName}");
        }

        // Создаем полную таблицу как в стандартных смарт-процессах
        $sql = "CREATE TABLE `{$this->tableName}` (
            `ID` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `TITLE` varchar(255) DEFAULT NULL,
            `CATEGORY_ID` int(10) unsigned DEFAULT NULL,
            `STAGE_ID` varchar(50) DEFAULT NULL,
            `PREVIOUS_STAGE_ID` varchar(50) DEFAULT NULL,
            `BEGIN_DATE` datetime DEFAULT NULL,
            `CLOSE_DATE` datetime DEFAULT NULL,
            `ASSIGNED_BY_ID` int(10) unsigned DEFAULT NULL,
            `OPENED` char(1) NOT NULL DEFAULT 'Y',
            `COMPANY_ID` int(10) unsigned DEFAULT NULL,
            `CONTACT_ID` int(10) unsigned DEFAULT NULL,
            `CONTACT_IDS` text,
            `OBSERVER_IDS` text,
            `SOURCE_ID` varchar(50) DEFAULT NULL,
            `SOURCE_DESCRIPTION` text,
            `CURRENCY_ID` varchar(3) DEFAULT NULL,
            `OPPORTUNITY` decimal(18,2) DEFAULT NULL,
            `TAX_VALUE` decimal(18,2) DEFAULT NULL,
            `EXCH_RATE` decimal(10,4) DEFAULT NULL,
            `ACCOUNT_CURRENCY_ID` varchar(3) DEFAULT NULL,
            `IS_MANUAL_OPPORTUNITY` char(1) DEFAULT 'N',
            `IS_NEW` char(1) DEFAULT NULL,
            `IS_RETURN_CUSTOMER` char(1) DEFAULT NULL,
            `IS_REPEATED_APPROACH` char(1) DEFAULT NULL,
            `PROBABILITY` int(3) DEFAULT NULL,
            `COMMENTS` text,
            `CREATED_BY` int(10) unsigned DEFAULT NULL,
            `CREATED_TIME` datetime DEFAULT NULL,
            `MOVED_BY` int(10) unsigned DEFAULT NULL,
            `MOVED_TIME` datetime DEFAULT NULL,
            `UPDATED_BY` int(10) unsigned DEFAULT NULL,
            `UPDATED_TIME` datetime DEFAULT NULL,
            `LAST_ACTIVITY_BY` int(10) unsigned DEFAULT NULL,
            `LAST_ACTIVITY_TIME` datetime DEFAULT NULL,
            `CLOSED` char(1) NOT NULL DEFAULT 'N',
            `BANKING_DETAILS` text,
            `HAS_EMAIL` char(1) DEFAULT 'N',
            `HAS_PHONE` char(1) DEFAULT 'N',
            `HAS_IMOL` char(1) DEFAULT 'N',
            `SEARCH_CONTENT` mediumtext,
            `ORIGINATOR_ID` varchar(255) DEFAULT NULL,
            `ORIGIN_ID` varchar(255) DEFAULT NULL,
            `FACE_ID` int(10) unsigned DEFAULT NULL,
            `LAST_ACTIVITY_DATE` date DEFAULT NULL,
            `WEBFORM_ID` int(10) unsigned DEFAULT NULL,
            `UF_FIRST_FIELD` varchar(255) DEFAULT NULL,
            `UF_SECOND_FIELD` varchar(255) DEFAULT NULL,
            PRIMARY KEY (`ID`),
            KEY `IX_CRM_DYNAMIC_CATEGORY_ID` (`CATEGORY_ID`),
            KEY `IX_CRM_DYNAMIC_STAGE_ID` (`STAGE_ID`),
            KEY `IX_CRM_DYNAMIC_ASSIGNED_BY_ID` (`ASSIGNED_BY_ID`),
            KEY `IX_CRM_DYNAMIC_CREATED_TIME` (`CREATED_TIME`),
            KEY `IX_CRM_DYNAMIC_UPDATED_TIME` (`UPDATED_TIME`),
            KEY `IX_CRM_DYNAMIC_CLOSE_DATE` (`CLOSE_DATE`),
            KEY `IX_CRM_DYNAMIC_COMPANY_ID` (`COMPANY_ID`),
            KEY `IX_CRM_DYNAMIC_CONTACT_ID` (`CONTACT_ID`),
            KEY `IX_CRM_DYNAMIC_LAST_ACTIVITY_TIME` (`LAST_ACTIVITY_TIME`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;";

        try {
            $connection->query($sql);
            $this->out("Таблица %s успешно создана", $this->tableName);
        } catch (\Exception $e) {
            $this->out("Ошибка при создании таблицы %s: %s", $this->tableName, $e->getMessage());
            throw $e;
        }
    }

    private function createFunnels()
    {
        $this->out("Создание воронок...");

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        // Создаем первую воронку
        $this->createCategory('Воронка 1', 10, 'FUNNEL_1', 1);

        // Создаем вторую воронку
        $this->createCategory('Воронка 2', 20, 'FUNNEL_2', 0);
    }

    private function createCategory($name, $sort, $code, $isDefault)
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        // Создаем воронку
        $data = [
            'ENTITY_TYPE_ID' => $this->entityTypeId,
            'NAME' => $name,
            'SORT' => $sort,
            'IS_DEFAULT' => $isDefault,
            'CODE' => $code,
            'CREATED_DATE' => date('Y-m-d H:i:s'),
        ];

        $fields = [];
        $values = [];

        foreach ($data as $field => $value) {
            $fields[] = $helper->quote($field);
            $values[] = "'" . $helper->forSql($value) . "'";
        }

        $sql = "INSERT INTO b_crm_item_category (" . implode(', ', $fields) . ") 
                VALUES (" . implode(', ', $values) . ")";

        $connection->query($sql);
        $categoryId = $connection->getInsertedId();

        $this->out("Создана воронка '$name'. ID: %s", $categoryId);

        return $categoryId;
    }

    private function createStages()
    {
        $this->out("Создание стадий...");

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        // Получаем созданные категории
        $categories = $connection->query("
            SELECT ID, CODE FROM b_crm_item_category 
            WHERE ENTITY_TYPE_ID = " . (int)$this->entityTypeId . "
            ORDER BY SORT ASC
        ")->fetchAll();

        if (empty($categories)) {
            $this->out("Категории не найдены, пропускаем создание стадий");
            return;
        }

        foreach ($categories as $index => $category) {
            $categoryId = $category['ID'];
            $categoryCode = $category['CODE'];
            $funnelNumber = $index + 1;

            $this->out("Создание стадий для воронки {$funnelNumber} ({$categoryCode})...");

            $entityId = 'DYNAMIC_' . $this->entityTypeId . '_CATEGORY_' . $categoryId;

            // Создаем 3 стадии
            for ($i = 1; $i <= 3; $i++) {
                $stageData = [
                    'ENTITY_ID' => $entityId,
                    'STATUS_ID' => 'F' . $funnelNumber . '_STAGE_' . $i,
                    'NAME' => "Стадия {$i}",
                    'NAME_INIT' => "Стадия {$i}",
                    'SORT' => $i * 10,
                    'COLOR' => $this->getStageColor($i),
                    'SEMANTICS' => $this->getStageSemantics($i),
                ];

                $fields = [];
                $values = [];

                foreach ($stageData as $field => $value) {
                    $fields[] = $helper->quote($field);
                    $values[] = "'" . $helper->forSql($value) . "'";
                }

                $sql = "INSERT INTO b_crm_status (" . implode(', ', $fields) . ") 
                        VALUES (" . implode(', ', $values) . ")";

                $connection->query($sql);
            }

            $this->out("Создано 3 стадии для воронки {$funnelNumber}");
        }
    }

    private function createUserFields()
    {
        $this->out("Создание пользовательских полей...");

        $entityId = 'CRM_' . $this->entityTypeId . '_DYNAMIC';
        $this->out("Entity ID для пользовательских полей: %s", $entityId);

        // Проверяем и удаляем существующие поля перед созданием
        $this->checkAndDeleteUserField($entityId, 'UF_FIRST_FIELD');
        $this->checkAndDeleteUserField($entityId, 'UF_SECOND_FIELD');

        // Поле для первой воронки
        $this->createUserField($entityId, 'UF_FIRST_FIELD', 'Первое поле', 'FIRST_FIELD', 100);

        // Поле для второй воронки
        $this->createUserField($entityId, 'UF_SECOND_FIELD', 'Второе поле', 'SECOND_FIELD', 200);
    }

    private function checkAndDeleteUserField($entityId, $fieldName)
    {
        $field = \CUserTypeEntity::GetList([], [
            'ENTITY_ID' => $entityId,
            'FIELD_NAME' => $fieldName
        ])->Fetch();

        if ($field) {
            $userTypeEntity = new \CUserTypeEntity();
            if ($userTypeEntity->Delete($field['ID'])) {
                $this->out("Удалено существующее поле: %s (ID: %s)", $fieldName, $field['ID']);
            } else {
                $this->out("Не удалось удалить поле: %s", $fieldName);
            }
        }
    }

    private function createUserField($entityId, $fieldName, $label, $xmlId, $sort)
    {
        // Проверяем еще раз, существует ли поле
        $existingField = \CUserTypeEntity::GetList([], [
            'ENTITY_ID' => $entityId,
            'FIELD_NAME' => $fieldName
        ])->Fetch();

        if ($existingField) {
            throw new \Exception("Поле $fieldName для объекта $entityId уже существует. ID: " . $existingField['ID']);
        }

        $field = new \CUserTypeEntity();
        $fieldData = [
            'ENTITY_ID' => $entityId,
            'FIELD_NAME' => $fieldName,
            'USER_TYPE_ID' => 'string',
            'XML_ID' => $xmlId,
            'SORT' => $sort,
            'MULTIPLE' => 'N',
            'MANDATORY' => 'N',
            'SHOW_FILTER' => 'I',
            'SHOW_IN_LIST' => 'Y',
            'EDIT_IN_LIST' => 'Y',
            'IS_SEARCHABLE' => 'Y',
            'EDIT_FORM_LABEL' => ['ru' => $label],
            'LIST_COLUMN_LABEL' => ['ru' => $label],
            'LIST_FILTER_LABEL' => ['ru' => $label],
            'SETTINGS' => [
                'DEFAULT_VALUE' => '',
                'SIZE' => 50,
                'ROWS' => 1,
                'MIN_LENGTH' => 0,
                'MAX_LENGTH' => 255,
            ]
        ];

        $result = $field->Add($fieldData);

        if ($result) {
            $this->out("Создано поле %s (ID: %s)", $fieldName, $result);
            return $result;
        } else {
            // Получаем детали ошибки
            global $APPLICATION;
            $ex = $APPLICATION->GetException();
            $errorMessage = $ex ? $ex->GetString() : 'Неизвестная ошибка при создании поля';
            throw new \Exception("Ошибка при создании поля $fieldName: $errorMessage");
        }
    }

    private function initializeDynamicType()
    {
        $this->out("Инициализация динамического типа...");
        $this->out("Смарт-процесс создан. Система автоматически подхватит тип при следующем обращении.");
    }

    private function forceCacheUpdate()
    {
        $this->out("Принудительное обновление кеша...");

        try {
            // Очищаем управляемый кеш
            if (class_exists('\Bitrix\Main\Data\ManagedCache')) {
                $managedCache = \Bitrix\Main\Application::getInstance()->getManagedCache();
                $managedCache->cleanAll();
                $this->out("Управляемый кеш очищен");
            }

            // Очищаем кеш пользовательских полей
            if (isset($GLOBALS['USER_FIELD_MANAGER']) && method_exists($GLOBALS['USER_FIELD_MANAGER'], 'CleanCache')) {
                $GLOBALS['USER_FIELD_MANAGER']->CleanCache();
                $this->out("Кеш пользовательских полей очищен");
            }

            $connection = Application::getConnection();

            $types = $connection->query("SELECT COUNT(*) as cnt FROM b_crm_dynamic_type")->fetch();
            $this->out("В системе %s смарт-процессов", $types['cnt']);

            $ourType = $connection->query("
                SELECT * FROM b_crm_dynamic_type 
                WHERE ENTITY_TYPE_ID = " . (int)$this->entityTypeId
            )->fetch();

            if ($ourType) {
                $this->out("Наш смарт-процесс найден в базе данных: %s", $ourType['NAME']);
            }

            $this->out("Кеш обновлен");

        } catch (\Exception $e) {
            $this->out("Ошибка при обновлении кеша: %s", $e->getMessage());
        }
    }

    private function createSuccessMarker()
    {
        // Создаем файл-маркер, что миграция выполнена успешно
        $markerFile = Application::getDocumentRoot() . '/upload/smart_process_migration_success.txt';
        file_put_contents($markerFile, "Миграция CreateSmartProcess20260121102959 выполнена успешно в " . date('Y-m-d H:i:s'));
    }

    private function forceSuccessfulMigration()
    {
        $this->out("Завершение миграции...");

        // Проверяем, что все создано в базе данных
        $connection = Application::getConnection();

        // Проверяем, что смарт-процесс существует в таблице
        $type = $connection->query("
            SELECT ENTITY_TYPE_ID, CODE, NAME 
            FROM b_crm_dynamic_type 
            WHERE ENTITY_TYPE_ID = " . (int)$this->entityTypeId
        )->fetch();

        if (!$type) {
            throw new \Exception("Смарт-процесс не найден в базе данных после создания");
        }

        $this->out("Проверка завершена. Смарт-процесс '%s' (код: %s) существует в базе данных.",
            $type['NAME'], $type['CODE']);

        // Проверяем, что таблица существует
        $tableExists = $connection->query("SHOW TABLES LIKE '{$this->tableName}'")->fetch();
        if (!$tableExists) {
            throw new \Exception("Таблица {$this->tableName} не найдена после создания");
        }

        $this->out("Таблица %s существует.", $this->tableName);

        // Проверяем, что созданы воронки
        $categoriesCount = $connection->query("
            SELECT COUNT(*) as cnt 
            FROM b_crm_item_category 
            WHERE ENTITY_TYPE_ID = " . (int)$this->entityTypeId
        )->fetch();

        if ($categoriesCount['cnt'] < 2) {
            throw new \Exception("Воронки не созданы. Найдено: " . $categoriesCount['cnt']);
        }

        $this->out("Создано воронок: %s", $categoriesCount['cnt']);

        // Проверяем, что созданы пользовательские поля
        $entityId = 'CRM_' . $this->entityTypeId . '_DYNAMIC';
        $fieldsCount = \CUserTypeEntity::GetList([], ['ENTITY_ID' => $entityId]);
        $count = 0;
        while ($fieldsCount->Fetch()) {
            $count++;
        }

        if ($count < 2) {
            throw new \Exception("Пользовательские поля не созданы. Найдено: " . $count);
        }

        $this->out("Создано пользовательских полей: %s", $count);

        // Если все проверки пройдены, возвращаем true
        return true;
    }

    private function getStageColor($stageNumber)
    {
        $colors = [
            1 => '#00C4FB',
            2 => '#47D1E2',
            3 => '#FFA900',
        ];

        return $colors[$stageNumber] ?? '#00C4FB';
    }

    private function getStageSemantics($stageNumber)
    {
        if ($stageNumber === 1) {
            return 'P';
        } elseif ($stageNumber === 2) {
            return 'S';
        } else {
            return 'F';
        }
    }

    private function createRoutingFile()
    {
        $this->out("Создание файла роутинга...");

        $routingContent = <<<'PHP'
<?php

use Bitrix\Main\Routing\RoutingConfigurator;
use Bitrix\Main\Loader;
use Bitrix\Main\Engine\Response\Json as JsonResponse;

return function (RoutingConfigurator $routes) {
    $routes->prefix('api')->group(function (RoutingConfigurator $routes) {
        // Эндпоинт для получения последнего добавленного элемента из второй воронки
        $routes->get('smart-process/last-from-funnel2', function () {
            
            if (!Loader::includeModule('crm')) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Модуль CRM не подключен'
                ]);
            }

            try {
                // Получаем смарт-процесс по коду
                $connection = \Bitrix\Main\Application::getConnection();
                $type = $connection->query("
                    SELECT ENTITY_TYPE_ID 
                    FROM b_crm_dynamic_type 
                    WHERE CODE = 'MY_SMART_PROCESS'
                    LIMIT 1
                ")->fetch();
                
                if (!$type) {
                    return new JsonResponse([
                        'success' => false,
                        'error' => 'Смарт-процесс MY_SMART_PROCESS не найден'
                    ]);
                }
                
                $entityTypeId = $type['ENTITY_TYPE_ID'];
                $tableName = 'b_crm_dynamic_' . $entityTypeId;
                
                // Проверяем существование таблицы
                $tableExists = $connection->query("SHOW TABLES LIKE '{$tableName}'")->fetch();
                if (!$tableExists) {
                    return new JsonResponse([
                        'success' => false,
                        'error' => 'Таблица элементов не существует'
                    ]);
                }
                
                // Получаем вторую воронку
                $category = $connection->query("
                    SELECT ID FROM b_crm_item_category 
                    WHERE ENTITY_TYPE_ID = " . (int)$entityTypeId . "
                    AND CODE = 'FUNNEL_2'
                    LIMIT 1
                ")->fetch();
                
                if (!$category) {
                    return new JsonResponse([
                        'success' => false,
                        'error' => 'Вторая воронка (FUNNEL_2) не найдена'
                    ]);
                }
                
                $categoryId = $category['ID'];
                
                // Прямой запрос к таблице
                $item = $connection->query("
                    SELECT 
                        ID, 
                        TITLE, 
                        STAGE_ID, 
                        CATEGORY_ID, 
                        CREATED_BY, 
                        CREATED_TIME,
                        UF_FIRST_FIELD,
                        UF_SECOND_FIELD
                    FROM {$tableName}
                    WHERE CATEGORY_ID = " . (int)$categoryId . "
                    ORDER BY ID DESC
                    LIMIT 1
                ")->fetch();
                
                if (!$item) {
                    return new JsonResponse([
                        'success' => true,
                        'data' => null,
                        'message' => 'Элементы во второй воронке не найдены'
                    ]);
                }
                
                $data = [
                    'id' => $item['ID'],
                    'title' => $item['TITLE'],
                    'stageId' => $item['STAGE_ID'],
                    'categoryId' => $item['CATEGORY_ID'],
                    'createdBy' => $item['CREATED_BY'],
                    'createdTime' => $item['CREATED_TIME'],
                    'firstField' => $item['UF_FIRST_FIELD'],
                    'secondField' => $item['UF_SECOND_FIELD']
                ];

                return new JsonResponse([
                    'success' => true,
                    'data' => $data
                ]);

            } catch (\Exception $e) {
                return new JsonResponse([
                    'success' => false,
                    'error' => $e->getMessage()
                ]);
            }
        });
    });
};
PHP;

        $filePath = Application::getDocumentRoot() . '/local/routes/smart_process.php';
        $dirPath = dirname($filePath);

        if (!file_exists($dirPath)) {
            mkdir($dirPath, 0755, true);
        }

        if (file_put_contents($filePath, $routingContent)) {
            $this->out("Создан файл роутинга: %s", $filePath);
            $this->out("Эндпоинт доступен по адресу: /api/smart-process/last-from-funnel2");
        } else {
            $this->out("Ошибка при создании файла роутинга");
        }
    }

    private function findFreeEntityId()
    {
        $minId = 128;
        $maxId = 192;

        $connection = Application::getConnection();

        // Получаем занятые ID
        $result = $connection->query("
            SELECT ENTITY_TYPE_ID 
            FROM b_crm_dynamic_type 
            WHERE ENTITY_TYPE_ID BETWEEN $minId AND $maxId
            ORDER BY ENTITY_TYPE_ID
        ");

        $occupied = [];
        while ($row = $result->fetch()) {
            $occupied[] = (int)$row['ENTITY_TYPE_ID'];
        }

        // Ищем свободный ID
        for ($id = $minId; $id <= $maxId; $id++) {
            if (!in_array($id, $occupied)) {
                return $id;
            }
        }

        return null;
    }

    private function addTestItem()
    {
        $this->out("Добавление тестовых элементов...");

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();

        // Получаем ID воронок
        $categories = $connection->query("
            SELECT ID, CODE FROM b_crm_item_category 
            WHERE ENTITY_TYPE_ID = " . (int)$this->entityTypeId . "
            ORDER BY SORT ASC
        ")->fetchAll();

        if (empty($categories)) {
            $this->out("Воронки не найдены, пропускаем создание тестовых элементов");
            return;
        }

        foreach ($categories as $index => $category) {
            $categoryId = $category['ID'];
            $categoryCode = $category['CODE'];
            $funnelNumber = $index + 1;

            // Получаем первую стадию для этой воронки
            $entityId = 'DYNAMIC_' . $this->entityTypeId . '_CATEGORY_' . $categoryId;
            $stage = $connection->query("
                SELECT STATUS_ID FROM b_crm_status 
                WHERE ENTITY_ID = '{$entityId}' 
                ORDER BY SORT ASC 
                LIMIT 1
            ")->fetch();

            if (!$stage) {
                $this->out("Стадии для воронки %s не найдены", $funnelNumber);
                continue;
            }

            // Создаем тестовый элемент
            $data = [
                'TITLE' => 'Тестовый элемент воронки ' . $funnelNumber,
                'CATEGORY_ID' => $categoryId,
                'STAGE_ID' => $stage['STATUS_ID'],
                'CREATED_BY' => 1,
                'CREATED_TIME' => date('Y-m-d H:i:s'),
                'UPDATED_BY' => 1,
                'UPDATED_TIME' => date('Y-m-d H:i:s'),
                'OPENED' => 'Y',
                'CLOSED' => 'N',
                'UF_FIRST_FIELD' => $funnelNumber == 1 ? 'Значение для первой воронки' : null,
                'UF_SECOND_FIELD' => $funnelNumber == 2 ? 'Значение для второй воронки' : null,
            ];

            $fields = [];
            $values = [];

            foreach ($data as $field => $value) {
                $fields[] = $helper->quote($field);
                $values[] = $value !== null ? "'" . $helper->forSql($value) . "'" : 'NULL';
            }

            $sql = "INSERT INTO {$this->tableName} (" . implode(', ', $fields) . ") 
                    VALUES (" . implode(', ', $values) . ")";

            $connection->query($sql);
            $itemId = $connection->getInsertedId();

            $this->out("Создан тестовый элемент ID: %s в воронке %s", $itemId, $funnelNumber);
        }
    }

    public function down()
    {
        Loader::includeModule('crm');

        $this->out("Начинаем откат миграции...");

        // Получаем EntityTypeId по коду
        $connection = Application::getConnection();
        $type = $connection->query("
            SELECT ENTITY_TYPE_ID, ID 
            FROM b_crm_dynamic_type 
            WHERE CODE = 'MY_SMART_PROCESS'
        ")->fetch();

        if ($type) {
            $entityTypeId = $type['ENTITY_TYPE_ID'];
            $tableName = 'b_crm_dynamic_' . $entityTypeId;

            $this->out("Найден смарт-процесс с EntityTypeId: %s", $entityTypeId);

            // Удаляем пользовательские поля
            $entityId = 'CRM_' . $entityTypeId . '_DYNAMIC';
            $this->deleteAllUserFieldsForEntity($entityId);

            // Удаляем стадии
            $connection->query("DELETE FROM b_crm_status WHERE ENTITY_ID LIKE 'DYNAMIC_{$entityTypeId}_%'");

            // Удаляем категории
            $connection->query("DELETE FROM b_crm_item_category WHERE ENTITY_TYPE_ID = " . (int)$entityTypeId);

            // Удаляем таблицу элементов
            $tableExists = $connection->query("SHOW TABLES LIKE '{$tableName}'")->fetch();
            if ($tableExists) {
                $connection->query("DROP TABLE IF EXISTS {$tableName}");
            }

            // Удаляем смарт-процесс
            $connection->query("DELETE FROM b_crm_dynamic_type WHERE ENTITY_TYPE_ID = " . (int)$entityTypeId);
        }

        // Удаляем файл роутинга
        $filePath = Application::getDocumentRoot() . '/local/routes/smart_process.php';
        if (file_exists($filePath)) {
            unlink($filePath);
        }

        // Удаляем файл-маркер
        $markerFile = Application::getDocumentRoot() . '/upload/smart_process_migration_success.txt';
        if (file_exists($markerFile)) {
            unlink($markerFile);
        }

        $this->out("Откат миграции выполнен");
        return true;
    }
}