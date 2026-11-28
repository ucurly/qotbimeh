# Foundation decisions
Use official WordPress Apache/PHP and MariaDB images in Compose for local parity. Pin application and database release tags and PHP minor line. Named volumes isolate runtime data from source. There are no generated PHP or JavaScript dependencies.
Use a minimal theme and distinct core plugin. Select no external business plugins until their workflows and free-tier constraints are evaluated.
Open decisions include hosting, private storage backend, provider contracts, commerce and OTP extensions, tariff schema, backup retention and final design language.
