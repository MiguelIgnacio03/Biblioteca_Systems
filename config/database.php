<?php
/**
 * Configuración de la base de datos del sistema de biblioteca
 * 
 * Esta clase maneja la conexión a la base de datos MySQL usando PDO
 * Incluye métodos para establecer y cerrar conexiones, y crear la BD si no existe
 */
class DatabaseConfig {
    // Propiedades de configuración de la base de datos
    private $hostName = 'localhost';
    private $userName = 'root';
    private $password = '';
    private $databaseName = 'library_management';
    private $charset = 'utf8mb4';
    
    // Objeto de conexión PDO
    public $connection;

    /**
     * Establece conexión con la base de datos
     * Si la base de datos no existe, la crea automáticamente
     * 
     * @return PDO|null Retorna el objeto PDO de conexión o null en caso de error
     */
    public function connect() {
        try {
            // Primero intentar conectar sin especificar la base de datos
            $dsn = "mysql:host=" . $this->hostName . ";charset=" . $this->charset;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            $tempConnection = new PDO($dsn, $this->userName, $this->password, $options);
            
            // Verificar si la base de datos existe, si no, crearla
            if (!$this->databaseExists($tempConnection)) {
                $this->createDatabase($tempConnection);
            }
            
            // Ahora conectar a la base de datos específica
            $dsn = "mysql:host=" . $this->hostName . ";dbname=" . $this->databaseName . ";charset=" . $this->charset;
            $this->connection = new PDO($dsn, $this->userName, $this->password, $options);
            
            // Verificar y crear las tablas si es necesario
            $this->createTablesIfNotExist();
            
            // Insertar datos iniciales si es la primera vez
            $this->insertInitialData();
            
        } catch(PDOException $exception) {
            // En producción, registrar en log en lugar de mostrar error
            error_log("Error de conexión: " . $exception->getMessage());
            return null;
        }
        
        return $this->connection;
    }

    /**
     * Verifica si la base de datos existe
     * 
     * @param PDO $connection Conexión temporal a MySQL
     * @return bool True si la base de datos existe
     */
    private function databaseExists($connection) {
        try {
            $query = "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = :database_name";
            $statement = $connection->prepare($query);
            $statement->bindParam(':database_name', $this->databaseName);
            $statement->execute();
            
            return $statement->fetch() !== false;
        } catch (PDOException $e) {
            error_log("Error verificando base de datos: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Crea la base de datos si no existe
     * 
     * @param PDO $connection Conexión temporal a MySQL
     * @return bool True si se creó exitosamente
     */
    private function createDatabase($connection) {
        try {
            $query = "CREATE DATABASE IF NOT EXISTS " . $this->databaseName . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
            $connection->exec($query);
            return true;
        } catch (PDOException $e) {
            error_log("Error creando base de datos: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Crea todas las tablas necesarias si no existen
     */
    private function createTablesIfNotExist() {
        try {
            // Crear tabla de usuarios
            $this->createUsersTable();
            
            // Crear tabla de autores
            $this->createAuthorsTable();
            
            // Crear tabla de libros
            $this->createBooksTable();
            
            // Crear tabla de préstamos
            $this->createLoansTable();
            
        } catch (PDOException $e) {
            error_log("Error creando tablas: " . $e->getMessage());
        }
    }

    /**
     * Crea la tabla de usuarios
     */
    private function createUsersTable() {
        $query = "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            first_name VARCHAR(50) NOT NULL,
            last_name VARCHAR(50) NOT NULL,
            role ENUM('admin', 'librarian', 'user') DEFAULT 'user',
            is_active BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $this->connection->exec($query);
    }

    /**
     * Crea la tabla de autores
     */
    private function createAuthorsTable() {
        $query = "CREATE TABLE IF NOT EXISTS authors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            nationality VARCHAR(50),
            birth_date DATE,
            biography TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $this->connection->exec($query);
    }

    /**
     * Crea la tabla de libros
     */
    private function createBooksTable() {
        $query = "CREATE TABLE IF NOT EXISTS books (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            isbn VARCHAR(20) UNIQUE NOT NULL,
            author_id INT NOT NULL,
            publication_year INT,
            genre VARCHAR(50),
            publisher VARCHAR(100),
            total_copies INT DEFAULT 1,
            available_copies INT DEFAULT 1,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (author_id) REFERENCES authors(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $this->connection->exec($query);
    }

    /**
     * Crea la tabla de préstamos
     */
    private function createLoansTable() {
        $query = "CREATE TABLE IF NOT EXISTS loans (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            book_id INT NOT NULL,
            loan_date DATE NOT NULL,
            due_date DATE NOT NULL,
            return_date DATE NULL,
            status ENUM('active', 'returned', 'overdue') DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $this->connection->exec($query);
    }

    /**
     * Inserta datos iniciales en el sistema
     */
    private function insertInitialData() {
        // Verificar si ya existen usuarios para no duplicar
        $checkQuery = "SELECT COUNT(*) as user_count FROM users";
        $statement = $this->connection->prepare($checkQuery);
        $statement->execute();
        $result = $statement->fetch(PDO::FETCH_ASSOC);
        
        if ($result['user_count'] == 0) {
            $this->insertDefaultUsers();
            $this->insertSampleAuthors();
            $this->insertSampleBooks();
        }
    }

    /**
     * Inserta usuarios por defecto
     */
    private function insertDefaultUsers() {
        $query = "INSERT INTO users (username, email, password_hash, first_name, last_name, role) VALUES 
                (:username, :email, :password_hash, :first_name, :last_name, :role)";
        
        $statement = $this->connection->prepare($query);
        
        // Usuario administrador
        $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $statement->execute([
            ':username' => 'admin',
            ':email' => 'admin@biblioteca.com',
            ':password_hash' => $adminPassword,
            ':first_name' => 'Administrador',
            ':last_name' => 'Sistema',
            ':role' => 'admin'
        ]);
        
        // Usuario bibliotecario
        $librarianPassword = password_hash('biblio123', PASSWORD_DEFAULT);
        $statement->execute([
            ':username' => 'bibliotecario',
            ':email' => 'biblio@biblioteca.com',
            ':password_hash' => $librarianPassword,
            ':first_name' => 'María',
            ':last_name' => 'González',
            ':role' => 'librarian'
        ]);
        
        // Usuario normal
        $userPassword = password_hash('user123', PASSWORD_DEFAULT);
        $statement->execute([
            ':username' => 'usuario',
            ':email' => 'usuario@biblioteca.com',
            ':password_hash' => $userPassword,
            ':first_name' => 'Carlos',
            ':last_name' => 'Rodríguez',
            ':role' => 'user'
        ]);
    }

    /**
     * Inserta autores de ejemplo
     */
    private function insertSampleAuthors() {
        $query = "INSERT INTO authors (name, nationality, birth_date, biography) VALUES 
                (:name, :nationality, :birth_date, :biography)";
        
        $statement = $this->connection->prepare($query);
        
        $authors = [
            [
                'name' => 'Gabriel García Márquez',
                'nationality' => 'Colombiana',
                'birth_date' => '1927-03-06',
                'biography' => 'Escritor, guionista, editor y periodista colombiano. En 1982 recibió el Premio Nobel de Literatura.'
            ],
            [
                'name' => 'Isabel Allende',
                'nationality' => 'Chilena', 
                'birth_date' => '1942-08-02',
                'biography' => 'Escritora chilena, miembro de la Academia Estadounidense de las Artes y las Letras desde 2004.'
            ],
            [
                'name' => 'Mario Vargas Llosa',
                'nationality' => 'Peruana',
                'birth_date' => '1936-03-28',
                'biography' => 'Escritor peruano, uno de los más importantes novelistas y ensayistas contemporáneos.'
            ],
            [
                'name' => 'Julio Cortázar',
                'nationality' => 'Argentina',
                'birth_date' => '1914-08-26',
                'biography' => 'Escritor, traductor e intelectual argentino. Maestro del relato corto y la narración breve.'
            ]
        ];
        
        foreach ($authors as $author) {
            $statement->execute($author);
        }
    }

    /**
     * Inserta libros de ejemplo
     */
    private function insertSampleBooks() {
        // Esperar un momento para que se creen los autores primero
        sleep(1);
        
        $query = "INSERT INTO books (title, isbn, author_id, publication_year, genre, publisher, total_copies, available_copies, description) VALUES 
                (:title, :isbn, :author_id, :publication_year, :genre, :publisher, :total_copies, :available_copies, :description)";
        
        $statement = $this->connection->prepare($query);
        
        $books = [
            [
                'title' => 'Cien años de soledad',
                'isbn' => '978-8437604947',
                'author_id' => 1,
                'publication_year' => 1967,
                'genre' => 'Realismo mágico',
                'publisher' => 'Editorial Sudamericana',
                'total_copies' => 5,
                'available_copies' => 5,
                'description' => 'Una obra maestra de la literatura hispanoamericana que narra la historia de la familia Buendía en el pueblo ficticio de Macondo.'
            ],
            [
                'title' => 'El amor en los tiempos del cólera',
                'isbn' => '978-0307389732', 
                'author_id' => 1,
                'publication_year' => 1985,
                'genre' => 'Novela',
                'publisher' => 'Editorial Sudamericana',
                'total_copies' => 3,
                'available_copies' => 3,
                'description' => 'Una historia de amor que atraviesa décadas, mostrando la persistencia del sentimiento amoroso a través del tiempo.'
            ],
            [
                'title' => 'La casa de los espíritus',
                'isbn' => '978-8401332080',
                'author_id' => 2,
                'publication_year' => 1982,
                'genre' => 'Novela',
                'publisher' => 'Plaza & Janés',
                'total_copies' => 4,
                'available_copies' => 4,
                'description' => 'Novela que narra la vida de la familia Trueba a lo largo de cuatro generaciones y retrata los acontecimientos políticos y sociales de un país latinoamericano.'
            ],
            [
                'title' => 'Eva Luna',
                'isbn' => '978-1501169961',
                'author_id' => 2,
                'publication_year' => 1987,
                'genre' => 'Novela',
                'publisher' => 'Plaza & Janés',
                'total_copies' => 3,
                'available_copies' => 3,
                'description' => 'Las aventuras de una joven contadora de historias que usa su imaginación para superar las dificultades de la vida.'
            ],
            [
                'title' => 'La ciudad y los perros',
                'isbn' => '978-8466333720',
                'author_id' => 3,
                'publication_year' => 1963,
                'genre' => 'Novela',
                'publisher' => 'Alfaguara',
                'total_copies' => 4,
                'available_copies' => 4,
                'description' => 'Novela que transcurre en el Colegio Militar Leoncio Prado y muestra la violencia y corrupción en la sociedad peruana.'
            ],
            [
                'title' => 'Rayuela',
                'isbn' => '978-8437604923',
                'author_id' => 4,
                'publication_year' => 1963,
                'genre' => 'Novela',
                'publisher' => 'Editorial Sudamericana',
                'total_copies' => 3,
                'available_copies' => 3,
                'description' => 'Una obra que revolucionó la narrativa en español, ofreciendo múltiples formas de lectura.'
            ]
        ];
        
        foreach ($books as $book) {
            $statement->execute($book);
        }
    }

    /**
     * Cierra la conexión a la base de datos
     */
    public function disconnect() {
        $this->connection = null;
    }
}
?>