--
-- Table structure for table `digginfocollection`
--

DROP TABLE IF EXISTS `digginfocollection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `digginfocollection` (
  `contentobject_id` int NOT NULL DEFAULT '0',
  `created` int NOT NULL DEFAULT '0',
  `creator_id` int NOT NULL DEFAULT '0',
  `id` int NOT NULL AUTO_INCREMENT,
  `modified` int DEFAULT '0',
  `user_identifier` varchar(34) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `digginfocollection_co_id_created` (`contentobject_id`,`created`)
) ENGINE=InnoDB AUTO_INCREMENT=400 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `digginfocollection_attribute`
--

DROP TABLE IF EXISTS `digginfocollection_attribute`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `digginfocollection_attribute` (
  `contentclass_attribute_id` int NOT NULL DEFAULT '0',
  `contentobject_attribute_id` int DEFAULT NULL,
  `contentobject_id` int DEFAULT NULL,
  `data_float` float DEFAULT NULL,
  `data_int` int DEFAULT NULL,
  `data_text` longtext,
  `id` int NOT NULL AUTO_INCREMENT,
  `informationcollection_id` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `digginfocollection_attr_cca_id` (`contentclass_attribute_id`),
  KEY `digginfocollection_attr_co_id` (`contentobject_id`),
  KEY `digginfocollection_attr_coa_id` (`contentobject_attribute_id`),
  KEY `digginfocollection_attr_ic_id` (`informationcollection_id`)
) ENGINE=InnoDB AUTO_INCREMENT=257 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

-- Dump completed on 2024-10-18 11:47:28
